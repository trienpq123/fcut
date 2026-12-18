#!/usr/bin/env python3
"""Detect Free Fire kill-feed events and retain their signal evidence."""

from __future__ import annotations

import argparse
import json
import os
import re
import subprocess
import sys
import time
import unicodedata
from collections import Counter
from pathlib import Path
from typing import Any


def strip_accents(text: str) -> str:
    """Bỏ dấu để từ khóa nhiều ngôn ngữ khớp với output OCR tiếng Anh."""
    text = text.replace("Đ", "D").replace("đ", "d")
    return "".join(
        char for char in unicodedata.normalize("NFKD", text) if not unicodedata.combining(char)
    )


def load_killfeed_patterns() -> tuple[tuple[str, re.Pattern[str]], ...]:
    """Đọc từ khóa kill feed nhiều ngôn ngữ từ JSON (FCUT_KILLFEED_TERMS ghi đè)."""
    path = Path(
        os.environ.get("FCUT_KILLFEED_TERMS")
        or Path(__file__).with_name("killfeed_terms.json")
    )
    try:
        data = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, json.JSONDecodeError) as exc:
        raise RuntimeError(f"Không đọc được file từ khóa kill feed {path}: {exc}") from exc
    patterns: list[tuple[str, re.Pattern[str]]] = []
    for label, phrases in data.items():
        if label.startswith("_") or not isinstance(phrases, list):
            continue
        for phrase in phrases:
            words = strip_accents(str(phrase)).upper().split()
            if words:
                body = r"\s*".join(re.escape(word) for word in words)
                patterns.append((label, re.compile(rf"\b{body}\b")))
    return tuple(patterns)


EVENT_PATTERNS: tuple[tuple[str, re.Pattern[str]], ...] = load_killfeed_patterns() + (
    # Some landscape HUDs expose the downed phase as kill-feed text rather
    # than the centered icon.  Keep this as a knock candidate only; it must
    # never promote a kill/headshot or receive a score by itself.
    # OCR may insert a few glyphs in the weapon/marker text (for example
    # ``knockgittown``); keep this permissive but require both anchors.
    ("Knock", re.compile(r"\bKNOCK\w{0,8}DOWN\b")),
)
OCR_DEDUPLICATION_SECONDS = 1.5
# Rule D7: OCR at t-0.1s, t and t+0.1s (not just adjacent 60fps frames, which
# share the same blur/compression artefact).
OCR_NEIGHBOUR_SECONDS = 0.1
# Gameplay-area detection for VODs with black bars or streamer overlay text.
CONTENT_SAMPLE_FRAMES = 12
CONTENT_BRIGHTNESS = 20
CONTENT_FILL_RATIO = 0.6
CONTENT_MIN_RATIO = 0.3
# Kill icon (white crawling figure on a yellow badge, centre-top, shown with
# the coin reward) matched against a mask made from the owner's screenshot.
# Language independent.  Thresholds calibrated on a small sample of
# video_3 (720p) frames only: a strong white-figure match (>= 0.65) needs a
# trace of yellow badge (>= 2%), a weaker one (>= 0.57) needs 5%; more than
# 25% yellow is a yellow wall/effect, not the badge.
KILL_ICON_TEMPLATE = Path(__file__).with_name("templates") / "kill_icon_mask.png"
KILL_ICON_MATCH = 0.57
KILL_ICON_STRONG_MATCH = 0.65
KILL_ICON_YELLOW_MIN = (0.02, 0.05)  # (strong match, weak match)
KILL_ICON_YELLOW_MAX = 0.25
KILL_ICON_WIDTHS = (0.03, 0.08)  # icon width as a ratio of gameplay width
KILL_ICON_SCALES = 8
_KILL_ICON_CACHE: dict[int, list[Any]] = {}
# A real icon appears briefly; anything matching at one spot all match long
# is a static HUD element and is dropped.
STATIC_ICON_MIN_HITS = 20
STATIC_ICON_HITS_PER_MINUTE = 2.0
AUDIO_SAMPLE_RATE = 16_000
# Audio rules from Audio-Nhan-Dien-Headshot.xlsx (language independent):
# energy per 0.1s; spike when > 2x the previous 0.5s; headshot = short
# (< 0.25s) and dominated by 2500-4000 Hz; knock = low 300-800 Hz, 0.4-0.6s;
# ignore < 300 Hz voice; last spike of a 0.5s chain; < -40 dBFS = no audio;
# headshot needs red damage within 0.3s.
AUDIO_WINDOW_SECONDS = 0.1
AUDIO_HOP_SECONDS = 0.05
AUDIO_BASELINE_SECONDS = 0.5
AUDIO_SPIKE_RATIO = 2.0
AUDIO_HEADSHOT_MAX_SECONDS = 0.25
AUDIO_CHAIN_SECONDS = 0.5
AUDIO_SILENT_DBFS = -40.0
AUDIO_MATCH_SECONDS = 0.3
AUDIO_BANDS = {"low": (300, 800), "mid": (1000, 2000), "high": (2500, 4000)}
# An audio headshot candidate is only checked when the frame scan saw a red
# damage-like hint shortly around it (sampling is 0.2s apart).
AUDIO_RED_HINT_WINDOW = (-0.2, 0.6)
LAYOUTS = ("auto", "top-right", "center-top", "lower-center")
# Long VODs are scanned as independent chunks so decoding and Tesseract can
# use several CPU cores.  Two minutes keeps per-chunk seek overhead small
# while still giving regular progress updates.
SCAN_CHUNK_SECONDS = 120.0


def default_workers() -> int:
    """Leave one core for the web/queue process; cap to limit RAM usage."""
    return max(1, min(6, (os.cpu_count() or 2) - 1))


def parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser(
        description="Detect kill-feed bằng OCR, damage đỏ và tín hiệu audio."
    )
    parser.add_argument("video", type=Path, help="Đường dẫn video đầu vào")
    parser.add_argument("--progress", action="store_true", help="Ghi tiến độ JSON trên stderr")
    parser.add_argument(
        "--sample-fps",
        type=float,
        default=5.0,
        help="Số frame tối đa đọc mỗi giây (mặc định: 5)",
    )
    parser.add_argument(
        "--tesseract-cmd",
        default=None,
        help="Đường dẫn executable tesseract nếu không có trong PATH",
    )
    parser.add_argument(
        "--layout",
        choices=LAYOUTS,
        default="auto",
        help="Profile vùng OCR: auto, top-right, center-top hoặc lower-center (mặc định: auto)",
    )
    parser.add_argument(
        "--workers",
        type=int,
        default=default_workers(),
        help="Số tiến trình quét/OCR song song (mặc định: số CPU - 1, tối đa 6; 1 = tuần tự)",
    )
    return parser.parse_args()


def normalise_ocr_text(text: str) -> str:
    """Chuẩn hóa hoa thường, dấu và khoảng trắng để dò từ khóa ổn định."""
    return " ".join(strip_accents(text).upper().split())


def find_events(text: str) -> list[str]:
    """Trả các nhãn sự kiện có mặt nguyên văn trong một kết quả OCR."""
    # Several phrases (languages) may map to one label; keep each label once.
    return list(dict.fromkeys(label for label, pattern in EVENT_PATTERNS if pattern.search(text)))


def crop_regions(frame: Any, layout: str = "auto") -> tuple[Any, ...]:
    """Lấy vùng kill feed theo tỷ lệ, không hardcode pixel."""
    height, width = frame.shape[:2]
    regions = {
        "top-right": ((0.0, 0.35, 0.55, 1.0),),
        "center-top": ((0.10, 0.40, 0.35, 0.75),),
        "lower-center": ((0.60, 0.90, 0.20, 0.85),),
        "auto": (
            (0.0, 0.35, 0.55, 1.0),
            (0.10, 0.40, 0.35, 0.75),
            (0.60, 0.90, 0.20, 0.85),
        ),
    }
    return tuple(
        frame[int(height * top) : int(height * bottom), int(width * left) : int(width * right)]
        for top, bottom, left, right in regions[layout]
    )


def ocr_frame(frame: Any, pytesseract: Any, layout: str) -> tuple[list[str], str]:
    # One Tesseract invocation per frame is materially cheaper than spawning
    # one process for each ROI.  Padding and stacking retain all configured
    # relative regions while keeping their text searchable together.
    import cv2

    crops = crop_regions(frame, layout)
    target_width = max((crop.shape[1] for crop in crops), default=0)
    stacked: list[Any] = []
    for crop in crops:
        if crop.shape[1] < target_width:
            crop = cv2.copyMakeBorder(
                crop,
                0,
                0,
                0,
                target_width - crop.shape[1],
                cv2.BORDER_CONSTANT,
                value=(0, 0, 0),
            )
        stacked.append(crop)
    canvas = cv2.vconcat(stacked) if stacked else frame
    if canvas.shape[1] > 640:
        scale = 640 / canvas.shape[1]
        canvas = cv2.resize(
            canvas,
            (640, max(1, round(canvas.shape[0] * scale))),
            interpolation=cv2.INTER_AREA,
        )
    combined_text = normalise_ocr_text(
        pytesseract.image_to_string(canvas, config="--psm 6")
    )
    return find_events(combined_text), combined_text


def red_damage_visual_hint(frame: Any, cv2: Any) -> dict[str, Any]:
    """Find red glyph-like clusters as a candidate-only hint.

    This intentionally does not assert that the clusters are damage numbers:
    red HUD effects and overlays can have the same shape.
    """
    height, width = frame.shape[:2]
    top, bottom = int(height * 0.18), int(height * 0.55)
    left, right = int(width * 0.20), int(width * 0.70)
    roi = frame[top:bottom, left:right]
    hsv = cv2.cvtColor(roi, cv2.COLOR_BGR2HSV)
    mask = (
        ((hsv[:, :, 0] <= 12) | (hsv[:, :, 0] >= 165))
        & (hsv[:, :, 1] >= 60)
        & (hsv[:, :, 2] >= 60)
    ).astype("uint8")
    kernel_size = max(1, round(min(roi.shape[:2]) * 0.01))
    mask = cv2.dilate(
        mask,
        cv2.getStructuringElement(cv2.MORPH_RECT, (kernel_size, kernel_size)),
        iterations=1,
    )
    count, _, stats, _ = cv2.connectedComponentsWithStats(mask, 8)
    roi_area = max(1, roi.shape[0] * roi.shape[1])
    components: list[dict[str, Any]] = []
    for x, y, box_width, box_height, area in stats[1:]:
        area_ratio = area / roi_area
        if not (
            0.002 <= area_ratio <= 0.03
            and 0.05 <= box_width / max(1, roi.shape[1]) <= 0.25
            and 0.05 <= box_height / max(1, roi.shape[0]) <= 0.25
        ):
            continue
        components.append(
            {
                "x_ratio": round((left + x) / width, 4),
                "y_ratio": round((top + y) / height, 4),
                "area_ratio": round(area_ratio, 5),
            }
        )
    return {
        "observed": len(components) >= 2,
        "components": components,
        "method": "cụm đỏ có hình dạng tương đối; chỉ là hint candidate, không phải OCR damage",
    }


def red_damage_signal(frame: Any, cv2: Any, pytesseract: Any) -> dict[str, Any]:
    """OCR số trên mask đỏ; tỷ lệ đỏ chỉ là proxy không tính vào 2/3.

    Hai chữ số trở lên đủ để giữ một gợi ý damage cho candidate knock, nhưng
    chỉ số từ 100 trở lên mới là tín hiệu damage hiện tại của rule 2/3.
    """
    height, width = frame.shape[:2]
    roi = frame[
        int(height * 0.15) : int(height * 0.75),
        int(width * 0.15) : int(width * 0.85),
    ]
    hsv = cv2.cvtColor(roi, cv2.COLOR_BGR2HSV)
    red_mask = (
        ((hsv[:, :, 0] <= 10) | (hsv[:, :, 0] >= 170))
        & (hsv[:, :, 1] >= 120)
        & (hsv[:, :, 2] >= 120)
    )
    red_ratio = float(red_mask.mean())
    masked = (red_mask.astype("uint8") * 255)
    enlarged = cv2.resize(masked, None, fx=2, fy=2, interpolation=cv2.INTER_NEAREST)
    if enlarged.shape[1] > 960:
        scale = 960 / enlarged.shape[1]
        enlarged = cv2.resize(
            enlarged,
            (960, max(1, round(enlarged.shape[0] * scale))),
            interpolation=cv2.INTER_AREA,
        )
    text = normalise_ocr_text(
        pytesseract.image_to_string(
            enlarged,
            config="--psm 11 -c tessedit_char_whitelist=0123456789",
        )
    )
    damage_values = [int(value) for value in re.findall(r"\b\d{2,3}\b", text)]
    observed = any(value >= 100 for value in damage_values)
    visual_hint = red_damage_visual_hint(frame, cv2)
    return {
        "observed": observed,
        "candidate_observed": bool(damage_values),
        "visual_hint": visual_hint["observed"],
        "visual_hint_components": visual_hint["components"],
        "damage_values": damage_values,
        "red_ratio_proxy": round(red_ratio, 5),
        "threshold": 100,
        "method": "OCR chữ số trên mask đỏ; visual_hint chỉ gợi ý, red_ratio_proxy không phải bằng chứng",
    }


def kill_icon_templates(cv2: Any, width: int) -> list[Any]:
    """Mẫu hình người trắng của icon hạ gục, scale theo chiều rộng gameplay."""
    if width not in _KILL_ICON_CACHE:
        base = cv2.imread(str(KILL_ICON_TEMPLATE), cv2.IMREAD_GRAYSCALE)
        if base is None:
            raise RuntimeError(f"Không đọc được mẫu icon: {KILL_ICON_TEMPLATE}")
        base = base.astype("float32") / 255.0
        low, high = KILL_ICON_WIDTHS
        templates = []
        for step in range(KILL_ICON_SCALES):
            template_width = max(8, round(width * (low + (high - low) * step / (KILL_ICON_SCALES - 1))))
            template_height = max(5, round(base.shape[0] * template_width / base.shape[1]))
            templates.append(
                cv2.resize(base, (template_width, template_height), interpolation=cv2.INTER_AREA)
            )
        _KILL_ICON_CACHE[width] = templates
    return _KILL_ICON_CACHE[width]


def kill_icon_signal(frame: Any, cv2: Any) -> dict[str, Any]:
    """Nhận icon hạ gục (người trắng trên huy hiệu vàng) ở giữa-phía trên.

    So khớp hình người trắng với mẫu ở nhiều tỉ lệ, rồi yêu cầu viền vàng
    quanh vị trí khớp với lượng vừa phải (loại mây trắng, tường vàng).
    """
    height, width = frame.shape[:2]
    left = int(width * 0.25)
    roi = frame[0 : int(height * 0.45), left : int(width * 0.75)]
    hsv = cv2.cvtColor(roi, cv2.COLOR_BGR2HSV)
    white = ((hsv[:, :, 1] < 70) & (hsv[:, :, 2] > 190)).astype("float32")
    best_score, best = 0.0, None
    for template in kill_icon_templates(cv2, width):
        template_height, template_width = template.shape[:2]
        if template_height >= roi.shape[0] or template_width >= roi.shape[1]:
            continue
        _, score, _, (x, y) = cv2.minMaxLoc(
            cv2.matchTemplate(white, template, cv2.TM_CCOEFF_NORMED)
        )
        if score > best_score:
            best_score, best = float(score), (x, y, template_width, template_height)
    if best is None:
        return {"observed": False, "score": 0.0}
    x, y, template_width, template_height = best
    pad_x, pad_y = int(template_width * 0.4), int(template_height * 0.6)
    box = hsv[
        max(0, y - pad_y) : y + template_height + pad_y,
        max(0, x - pad_x) : x + template_width + pad_x,
    ]
    yellow = (
        (box[:, :, 0] >= 15) & (box[:, :, 0] <= 40) & (box[:, :, 1] >= 100) & (box[:, :, 2] >= 120)
    )
    yellow_ratio = float(yellow.mean()) if yellow.size else 0.0
    yellow_min = KILL_ICON_YELLOW_MIN[0 if best_score >= KILL_ICON_STRONG_MATCH else 1]
    return {
        "observed": best_score >= KILL_ICON_MATCH
        and yellow_min <= yellow_ratio <= KILL_ICON_YELLOW_MAX,
        "score": round(best_score, 3),
        "yellow_ratio": round(yellow_ratio, 3),
        "x_ratio": round((left + x + template_width / 2) / width, 4),
        "y_ratio": round((y + template_height / 2) / height, 4),
    }


def longest_run(mask: Any) -> tuple[int, int] | None:
    """Trả [start, end) của đoạn True dài nhất."""
    best: tuple[int, int] | None = None
    start: int | None = None
    for index, value in enumerate(list(mask) + [False]):
        if value and start is None:
            start = index
        elif not value and start is not None:
            if best is None or index - start > best[1] - best[0]:
                best = (start, index)
            start = None
    return best


def detect_content_box(
    video: str, cv2: Any, total_frames: int
) -> tuple[int, int, int, int] | None:
    """Tìm vùng gameplay (x, y, w, h) khi VOD có viền đen/overlay chữ.

    Lấy trung vị độ phủ pixel sáng của từng hàng/cột trên nhiều frame rải đều;
    hàng chữ overlay trên nền đen chỉ phủ thưa nên bị loại.  Trả None nếu
    gameplay đã chiếm gần trọn khung hoặc kết quả bất thường.
    """
    import numpy as np

    capture = cv2.VideoCapture(video)
    masks: list[Any] = []
    try:
        indexes = (
            [int(total_frames * (i + 0.5) / CONTENT_SAMPLE_FRAMES) for i in range(CONTENT_SAMPLE_FRAMES)]
            if total_frames > 0
            else [0]
        )
        for index in indexes:
            if index > 0:
                capture.set(cv2.CAP_PROP_POS_FRAMES, index)
            ok, frame = capture.read()
            if ok:
                masks.append(cv2.cvtColor(frame, cv2.COLOR_BGR2GRAY) > CONTENT_BRIGHTNESS)
    finally:
        capture.release()
    if not masks:
        return None
    height, width = masks[0].shape
    rows = longest_run(np.median(np.stack([m.mean(axis=1) for m in masks]), axis=0) >= CONTENT_FILL_RATIO)
    if rows is None:
        return None
    top, bottom = rows
    cols = longest_run(
        np.median(np.stack([m[top:bottom].mean(axis=0) for m in masks]), axis=0) >= CONTENT_FILL_RATIO
    )
    if cols is None:
        return None
    left, right = cols
    # Even offsets/sizes keep FFmpeg's yuv420p crop valid.
    x, y = left - left % 2, top - top % 2
    w, h = (right - x) - (right - x) % 2, (bottom - y) - (bottom - y) % 2
    if w < width * CONTENT_MIN_RATIO or h < height * CONTENT_MIN_RATIO:
        return None
    if w >= width * 0.98 and h >= height * 0.98:
        return None
    return x, y, w, h


def crop_content(frame: Any, box: tuple[int, int, int, int] | None) -> Any:
    if box is None:
        return frame
    x, y, w, h = box
    return frame[y : y + h, x : x + w]


def read_audio(video_path: Path) -> tuple[Any | None, str | None]:
    """Đọc audio thành PCM; thiếu track/ffmpeg chỉ làm tín hiệu unavailable."""
    try:
        import numpy as np
    except ImportError:
        return None, "Thiếu numpy nên không thể đọc tín hiệu audio"

    command = [
        "ffmpeg",
        "-v",
        "error",
        "-i",
        str(video_path),
        "-vn",
        "-ac",
        "1",
        "-ar",
        str(AUDIO_SAMPLE_RATE),
        "-f",
        "s16le",
        "pipe:1",
    ]
    result = subprocess.run(command, capture_output=True, check=False)
    if result.returncode != 0:
        detail = result.stderr.decode(errors="replace").strip()
        return None, detail or "Không đọc được audio bằng FFmpeg"
    samples = np.frombuffer(result.stdout, dtype=np.int16)
    if samples.size == 0:
        return None, "Video không có audio track hoặc audio rỗng"
    # Keep PCM as int16; convert only the short windows used for evidence.
    return samples, None


def audio_spikes(samples: Any | None) -> tuple[list[dict[str, Any]], str | None]:
    """Tìm và phân loại spike âm thanh theo rule trong tài liệu audio.

    Không phụ thuộc ngôn ngữ game.  Ngưỡng lấy từ tài liệu Phase 1, chưa được
    đo trên VOD thật; đây là tín hiệu phụ, chỉ tính khi khớp damage đỏ.
    """
    if samples is None:
        return [], None
    import numpy as np

    signal = samples.astype(np.float32) / 32768.0
    # "No audio" means even the loud parts are quiet.  A whole-VOD mean is
    # dragged down by lobby/menu silence (video_3: mean -41.7 dB with 0 dB
    # peaks), so use the level of the loudest 5% of one-second windows.
    second = AUDIO_SAMPLE_RATE
    usable = signal[: signal.size // second * second].reshape(-1, second) if signal.size >= second else signal.reshape(1, -1)
    window_rms = np.sqrt(np.mean(usable * usable, axis=1))
    dbfs = 20 * np.log10(float(np.percentile(window_rms, 95)) + 1e-12)
    if dbfs < AUDIO_SILENT_DBFS:
        return [], f"Audio quá nhỏ (mức 5% đoạn to nhất {dbfs:.1f} dBFS < {AUDIO_SILENT_DBFS:.0f}); chỉ dùng hình ảnh"
    window = int(AUDIO_WINDOW_SECONDS * AUDIO_SAMPLE_RATE)
    hop = int(AUDIO_HOP_SECONDS * AUDIO_SAMPLE_RATE)
    count = (signal.size - window) // hop + 1
    if count <= 1:
        return [], None
    freqs = np.fft.rfftfreq(window, 1 / AUDIO_SAMPLE_RATE)
    masks = {"total": freqs >= 300}
    masks.update({name: (freqs >= lo) & (freqs <= hi) for name, (lo, hi) in AUDIO_BANDS.items()})
    energy = {name: np.empty(count, dtype=np.float32) for name in masks}
    hann = np.hanning(window).astype(np.float32)
    offsets = np.arange(window)
    for block in range(0, count, 4096):
        rows = np.arange(block, min(count, block + 4096))
        frames = signal[rows[:, None] * hop + offsets] * hann
        spectrum = np.abs(np.fft.rfft(frames, axis=1)) ** 2
        for name, mask in masks.items():
            energy[name][rows] = spectrum[:, mask].sum(axis=1)
    total = energy["total"]
    lookback = int(AUDIO_BASELINE_SECONDS / AUDIO_HOP_SECONDS)
    cumulative = np.concatenate(([0.0], np.cumsum(total, dtype=np.float64)))
    floor = float(np.median(total))
    spikes: list[dict[str, Any]] = []
    index = lookback
    while index < count:
        baseline = (cumulative[index] - cumulative[index - lookback]) / lookback
        if not (baseline > 0 and total[index] > AUDIO_SPIKE_RATIO * baseline and total[index] > floor):
            index += 1
            continue
        end = index
        while end < count and total[end] > AUDIO_SPIKE_RATIO * baseline:
            end += 1
        peak = index + int(np.argmax(total[index:end]))
        duration = (end - index) * AUDIO_HOP_SECONDS + (AUDIO_WINDOW_SECONDS - AUDIO_HOP_SECONDS)
        shares = {name: float(energy[name][peak] / max(total[peak], 1e-12)) for name in AUDIO_BANDS}
        dominant = max(shares, key=shares.__getitem__)
        if dominant == "high" and duration <= AUDIO_HEADSHOT_MAX_SECONDS + AUDIO_HOP_SECONDS:
            kind = "headshot"
        elif dominant == "low" and 0.35 <= duration <= 0.7:
            kind = "knock"
        else:
            kind = "other"
        spikes.append(
            {
                "time": round((peak * hop + window / 2) / AUDIO_SAMPLE_RATE, 3),
                "class": kind,
                "duration_seconds": round(duration, 3),
                "ratio": round(float(total[peak] / baseline), 2),
                "band_share": {name: round(value, 3) for name, value in shares.items()},
            }
        )
        index = end
    # Rapid fire: keep only the last headshot-like spike of each 0.5s chain.
    kept: list[dict[str, Any]] = []
    for spike in spikes:
        if (
            spike["class"] == "headshot"
            and kept
            and kept[-1]["class"] == "headshot"
            and spike["time"] - kept[-1]["time"] < AUDIO_CHAIN_SECONDS
        ):
            kept[-1] = spike
        else:
            kept.append(spike)
    return kept, None


def audio_evidence(
    spikes: list[dict[str, Any]], available: bool, timestamp: float, event: str
) -> dict[str, Any]:
    """Tín hiệu audio cho 2/3: có spike headshot trong ±0.3s quanh mốc."""
    if not available:
        return {"available": False, "observed": False}
    nearby = [s for s in spikes if abs(s["time"] - timestamp) <= AUDIO_MATCH_SECONDS]
    headshot = [s for s in nearby if s["class"] == "headshot"]
    return {
        "available": True,
        "observed": bool(headshot) and event != "Knock",
        "spikes": nearby,
        "match_seconds": AUDIO_MATCH_SECONDS,
        "method": (
            "spike năng lượng > 2x so với 0.5s trước, ngắn <= 0.25s, trội dải "
            "2500-4000 Hz (rule tài liệu audio); ngưỡng chưa đo trên VOD thật"
        ),
    }


def read_neighbour_frames(
    video_path: Path,
    frame_index: int,
    neighbour_step: int,
    content_box: tuple[int, int, int, int] | None,
) -> list[tuple[int, Any]]:
    import cv2

    capture = cv2.VideoCapture(str(video_path))
    frames: list[tuple[int, Any]] = []
    try:
        for offset in (-neighbour_step, 0, neighbour_step):
            index = max(0, frame_index + offset)
            capture.set(cv2.CAP_PROP_POS_FRAMES, index)
            ok, frame = capture.read()
            if ok:
                frames.append((index, crop_content(frame, content_box)))
    finally:
        capture.release()
    return frames


def confirm_candidate(
    video_path: Path,
    candidate: dict[str, Any],
    pytesseract: Any,
    cv2: Any,
    audio: dict[str, Any],
    layout: str,
    metrics: dict[str, float],
    neighbour_step: int,
    content_box: tuple[int, int, int, int] | None,
) -> dict[str, Any]:
    frames = read_neighbour_frames(video_path, candidate["frame"], neighbour_step, content_box)
    ocr_frames: list[dict[str, Any]] = []
    damage_signals: list[dict[str, Any]] = []
    kill_icons: list[dict[str, Any]] = []
    for index, frame in frames:
        if index == candidate["frame"] and "scan_ocr" in candidate:
            labels, text = candidate["scan_ocr"]
        else:
            labels, text = timed_ocr(metrics, ocr_frame, frame, pytesseract, layout)
        ocr_frames.append({"frame": index, "labels": labels, "text": text})
        damage = candidate.get("scan_damage") if index == candidate["frame"] else None
        if damage is None:
            damage = timed_ocr(metrics, red_damage_signal, frame, cv2, pytesseract)
        damage_signals.append({"frame": index, **damage})
        kill_icons.append({"frame": index, **kill_icon_signal(frame, cv2)})

    ocr_observed = any(candidate["event"] in item["labels"] for item in ocr_frames)
    damage_observed = any(item["observed"] for item in damage_signals)
    max_damage_ratio = max(
        (item["red_ratio_proxy"] for item in damage_signals),
        default=0.0,
    )
    damage_values = sorted(
        {value for item in damage_signals for value in item["damage_values"]}
    )
    icon_observed = any(item["observed"] for item in kill_icons)
    damage_candidate = any(
        item["candidate_observed"] or item["visual_hint"] for item in damage_signals
    )
    damage_visual_hint = any(item["visual_hint"] for item in damage_signals)
    signals = {
        "ocr": {
            "observed": ocr_observed,
            "frames": ocr_frames,
            "required_frames": 3,
        },
        "damage_red": {
            "observed": damage_observed,
            "damage_values": damage_values,
            "max_red_ratio_proxy": round(max_damage_ratio, 5),
            "threshold": 100,
            "frames": damage_signals,
            "method": "OCR chữ số trên mask đỏ; màu đỏ đơn thuần không tính",
        },
        "kill_icon": {
            "observed": icon_observed,
            "frames": kill_icons,
            "method": (
                "so khớp mẫu hình người trắng + viền vàng của icon hạ gục; không phụ thuộc "
                "ngôn ngữ, cùng nhóm tín hiệu kill feed với OCR (không tính 2 lần)"
            ),
        },
        "audio": audio,
    }
    evidence = [name for name, signal in signals.items() if signal.get("observed")]
    if candidate["event"] == "Knock":
        # A knocked-down text line cannot establish headshot or kill.
        status = "uncertain"
    else:
        # Rule D1: 2 of 3 signals.  Kill-feed text and the kill icon are two
        # readings of the same kill-feed signal, so they count once.
        groups = (ocr_observed or icon_observed) + damage_observed + bool(audio.get("observed"))
        status = "confirmed" if groups >= 2 else "uncertain"
    return {
        "event": candidate["event"],
        "classification": (
            "knock_candidate"
            if candidate["event"] == "Knock"
            else "audio_candidate"
            if candidate.get("source") == "audio"
            else "kill_icon_candidate"
            if candidate.get("source") == "icon"
            else "kill_feed_candidate"
        ),
        "status": status,
        "observed_at_seconds": round(candidate["timestamp"], 3),
        "frame": candidate["frame"],
        "evidence": evidence,
        "hints": [
            hint
            for hint, present in (
                ("damage_red_candidate", damage_candidate and not damage_visual_hint),
                ("damage_red_visual_hint", damage_visual_hint),
            )
            if present
        ],
        "signals": signals,
    }


def timed_ocr(metrics: dict[str, float], function: Any, *args: Any) -> Any:
    start = time.monotonic()
    try:
        return function(*args)
    finally:
        metrics["ocr_seconds"] += time.monotonic() - start
        metrics["ocr_calls"] += 1


def load_modules(tesseract_cmd: str | None) -> tuple[Any, Any]:
    try:
        import cv2
        import pytesseract
    except ImportError as exc:
        raise RuntimeError(
            "Thiếu dependency Python; hãy cài worker/requirements-detect.txt"
        ) from exc
    if tesseract_cmd:
        pytesseract.pytesseract.tesseract_cmd = tesseract_cmd
    return cv2, pytesseract


def new_metrics() -> dict[str, float]:
    return {"ocr_seconds": 0.0, "ocr_calls": 0}


def scan_chunk(job: dict[str, Any]) -> dict[str, Any]:
    """Quét một đoạn frame [start, end); end=None nghĩa là tới hết video.

    Chạy được trong tiến trình con nên chỉ nhận/trả dữ liệu pickle được.
    """
    cv2, pytesseract = load_modules(job["tesseract_cmd"])
    start, end = job["start"], job["end"]
    frame_step, fps, layout = job["frame_step"], job["fps"], job["layout"]
    metrics = new_metrics()
    candidates: list[dict[str, Any]] = []
    red_hint_times: list[float] = []
    frames_read = 0
    frame_index = start
    capture = cv2.VideoCapture(job["video"])
    if not capture.isOpened():
        raise RuntimeError(f"Không mở được video: {job['video']}")
    try:
        if start > 0:
            capture.set(cv2.CAP_PROP_POS_FRAMES, start)
        while end is None or frame_index < end:
            if not capture.grab():
                break
            frames_read += 1
            if frame_index % frame_step != 0:
                frame_index += 1
                continue
            ok, frame = capture.retrieve()
            if not ok:
                raise RuntimeError(f"Không giải mã được frame mẫu {frame_index}")
            frame = crop_content(frame, job["content_box"])
            # Cheap template/colour screening first; Tesseract and OCR damage
            # are reserved for frames that can plausibly contain an event.
            icon_hint = kill_icon_signal(frame, cv2)
            red_hint = red_damage_visual_hint(frame, cv2)
            if red_hint["observed"]:
                red_hint_times.append(frame_index / fps)
            if not (icon_hint["observed"] or red_hint["observed"]):
                frame_index += 1
                continue
            labels, text = timed_ocr(metrics, ocr_frame, frame, pytesseract, layout)
            for label in labels:
                candidates.append(
                    {
                        "event": label,
                        "timestamp": frame_index / fps,
                        "frame": frame_index,
                        "text": text,
                        "scan_ocr": (labels, text),
                    }
                )
            # The kill icon is a language-independent kill-feed reading; it
            # becomes a "Kill" candidate that still needs damage >= 100 or a
            # headshot sound to be confirmed (rule D1).
            if icon_hint["observed"]:
                candidates.append(
                    {
                        "event": "Kill",
                        "source": "icon",
                        "timestamp": frame_index / fps,
                        "frame": frame_index,
                        "text": text,
                        "scan_ocr": (labels, text),
                        "scan_damage": timed_ocr(metrics, red_damage_signal, frame, cv2, pytesseract),
                        "icon_pos": (round(icon_hint["x_ratio"], 2), round(icon_hint["y_ratio"], 2)),
                    }
                )
            frame_index += 1
    finally:
        capture.release()
    return {
        "candidates": candidates,
        "frames_read": frames_read,
        "end_frame": frame_index,
        "red_hint_times": red_hint_times,
        "metrics": metrics,
    }


def confirm_job(job: dict[str, Any]) -> dict[str, Any]:
    cv2, pytesseract = load_modules(job["tesseract_cmd"])
    metrics = new_metrics()
    event = confirm_candidate(
        Path(job["video"]),
        job["candidate"],
        pytesseract,
        cv2,
        job["audio"],
        job["layout"],
        metrics,
        job["neighbour_step"],
        job["content_box"],
    )
    return {"event": event, "metrics": metrics}


def run_jobs(function: Any, jobs: list[dict[str, Any]], workers: int) -> Any:
    """Chạy job theo thứ tự đầu vào; nhiều worker dùng process pool spawn."""
    if workers <= 1 or len(jobs) <= 1:
        for job in jobs:
            yield function(job)
        return
    import multiprocessing

    # spawn avoids forking a process that already holds OpenCV/FFmpeg state.
    with multiprocessing.get_context("spawn").Pool(min(workers, len(jobs))) as pool:
        yield from pool.imap(function, jobs)


def detect_events(
    video_path: Path,
    sample_fps: float = 5.0,
    tesseract_cmd: str | None = None,
    layout: str = "auto",
    progress: bool = False,
    workers: int = 1,
) -> tuple[list[dict[str, Any]], dict[str, Any]]:
    """Phát hiện event OCR và gắn trạng thái 2/3 cùng bằng chứng tín hiệu."""
    cv2, _ = load_modules(tesseract_cmd)
    # Tesseract's own OpenMP threads compete with parallel worker processes
    # and are slower on small images; one thread per call is recommended for
    # parallel use.  An explicit value from the environment is respected.
    os.environ.setdefault("OMP_THREAD_LIMIT", "1")
    started = time.monotonic()
    metrics = new_metrics()

    def emit(stage: str, **values: Any) -> None:
        if progress:
            print("FCUT_PROGRESS " + json.dumps({"stage": stage, "elapsed_seconds": round(time.monotonic() - started, 1), "workers": workers, **metrics, **values}), file=sys.stderr, flush=True)

    def add_metrics(values: dict[str, float]) -> None:
        metrics["ocr_seconds"] += values["ocr_seconds"]
        metrics["ocr_calls"] += values["ocr_calls"]

    emit("audio")
    audio_started = time.monotonic()
    audio_samples, audio_error = read_audio(video_path)
    spikes, silent_note = audio_spikes(audio_samples)
    audio_available = audio_samples is not None and silent_note is None
    audio_error = audio_error or silent_note
    audio_samples = None  # PCM no longer needed; free memory before scanning
    metrics["audio_seconds"] = round(time.monotonic() - audio_started, 1)
    capture = cv2.VideoCapture(str(video_path))
    if not capture.isOpened():
        raise RuntimeError(f"Không mở được video: {video_path}")
    fps = float(capture.get(cv2.CAP_PROP_FPS))
    total_frames = int(capture.get(cv2.CAP_PROP_FRAME_COUNT))
    frame_width = int(capture.get(cv2.CAP_PROP_FRAME_WIDTH)) or None
    frame_height = int(capture.get(cv2.CAP_PROP_FRAME_HEIGHT)) or None
    capture.release()
    if fps <= 0:
        raise RuntimeError("Không đọc được FPS của video")
    emit("content_box")
    content_box = detect_content_box(str(video_path), cv2, total_frames)

    frame_step = max(1, round(fps / sample_fps))
    total_seconds = total_frames / fps if total_frames > 0 else None
    # Chunk boundaries are multiples of frame_step, so the sampled frames are
    # the same grid as a sequential scan.  The last chunk always reads to EOF
    # because container frame counts are only estimates.  Chunks are also used
    # with one worker so progress is still reported per chunk.
    chunk_frames = frame_step * max(1, round(SCAN_CHUNK_SECONDS * fps / frame_step))
    if total_frames <= chunk_frames:
        bounds: list[tuple[int, int | None]] = [(0, None)]
    else:
        starts = list(range(0, total_frames, chunk_frames))
        bounds = [(s, s + chunk_frames) for s in starts[:-1]] + [(starts[-1], None)]
    common = {
        "video": str(video_path),
        "tesseract_cmd": tesseract_cmd,
        "layout": layout,
        "content_box": content_box,
    }
    scan_jobs = [
        {**common, "start": s, "end": e, "frame_step": frame_step, "fps": fps}
        for s, e in bounds
    ]

    candidates: list[dict[str, Any]] = []
    red_hint_times: list[float] = []
    frames_read = 0
    last_frame = 0
    scan_started = time.monotonic()
    emit("scan", scanned_seconds=0, total_seconds=total_seconds, scan_seconds=0)
    for result in run_jobs(scan_chunk, scan_jobs, workers):
        candidates.extend(result["candidates"])
        red_hint_times.extend(result["red_hint_times"])
        frames_read += result["frames_read"]
        last_frame = max(last_frame, result["end_frame"])
        add_metrics(result["metrics"])
        emit("scan", scanned_seconds=round(last_frame / fps, 1), total_seconds=total_seconds, scan_seconds=round(time.monotonic() - scan_started, 1))
    if frames_read == 0:
        raise RuntimeError("Không đọc được frame nào từ video")
    metrics["scan_seconds"] = round(time.monotonic() - scan_started, 1)

    # Language-independent candidates: a headshot-like audio spike close to a
    # red damage-like hint.  Confirmation still needs OCR'd damage >= 100 (or
    # kill feed text) for the 2/3 rule.
    import bisect

    red_hint_times.sort()
    audio_candidates = 0
    for spike in spikes:
        if spike["class"] != "headshot":
            continue
        lo = bisect.bisect_left(red_hint_times, spike["time"] + AUDIO_RED_HINT_WINDOW[0])
        if lo >= len(red_hint_times) or red_hint_times[lo] > spike["time"] + AUDIO_RED_HINT_WINDOW[1]:
            continue
        candidates.append(
            {
                "event": "Headshot",
                "timestamp": spike["time"],
                "frame": round(spike["time"] * fps),
                "text": "",
                "source": "audio",
            }
        )
        audio_candidates += 1
    candidates.sort(key=lambda item: item["timestamp"])

    # Deduplicate before the expensive confirmation, same rule as before.
    selected: list[dict[str, Any]] = []
    last_seen: dict[str, float] = {}
    for candidate in candidates:
        previous_seen = last_seen.get(candidate["event"])
        last_seen[candidate["event"]] = candidate["timestamp"]
        if (
            previous_seen is not None
            and candidate["timestamp"] - previous_seen
            < OCR_DEDUPLICATION_SECONDS
        ):
            continue
        selected.append(candidate)

    # Drop icon candidates that keep firing at one spot: that is a static HUD
    # element, not a transient kill icon.  Text/audio candidates are untouched.
    icon_hits = Counter(c["icon_pos"] for c in selected if "icon_pos" in c)
    icon_limit = max(STATIC_ICON_MIN_HITS, STATIC_ICON_HITS_PER_MINUTE * last_frame / fps / 60)
    static_icons = {pos for pos, hits in icon_hits.items() if hits > icon_limit}
    suppressed = sum(icon_hits[pos] for pos in static_icons)
    selected = [
        c for c in selected
        if c.get("icon_pos") not in static_icons
    ]
    neighbour_step = max(1, round(OCR_NEIGHBOUR_SECONDS * fps))

    confirm_jobs = [
        {
            **common,
            "candidate": candidate,
            "audio": audio_evidence(spikes, audio_available, candidate["timestamp"], candidate["event"]),
            "neighbour_step": neighbour_step,
        }
        for candidate in selected
    ]
    scanned_seconds = round(last_frame / fps, 1)
    events: list[dict[str, Any]] = []
    last_progress = 0.0
    emit("confirm", scanned_seconds=scanned_seconds, total_seconds=total_seconds, candidates_done=0, candidates_total=len(selected))
    for result in run_jobs(confirm_job, confirm_jobs, workers):
        events.append(result["event"])
        add_metrics(result["metrics"])
        if time.monotonic() - last_progress >= 2:
            emit("confirm", scanned_seconds=scanned_seconds, total_seconds=total_seconds, candidates_done=len(events), candidates_total=len(selected))
            last_progress = time.monotonic()

    return events, {
        "audio_available": audio_available,
        "audio_spikes": {
            "headshot": sum(1 for spike in spikes if spike["class"] == "headshot"),
            "knock": sum(1 for spike in spikes if spike["class"] == "knock"),
            "other": sum(1 for spike in spikes if spike["class"] == "other"),
            "headshot_candidates_near_red_hint": audio_candidates,
        },
        "killfeed_labels": sorted({label for label, _ in EVENT_PATTERNS}),
        "audio_note": audio_error,
        "frame_width": frame_width,
        "frame_height": frame_height,
        "orientation": (
            "landscape"
            if frame_width is not None
            and frame_height is not None
            and frame_width >= frame_height
            else "portrait"
        ),
        "layout": layout,
        "confirmation_rule": "confirmed khi ít nhất 2/3 tín hiệu (kill feed OCR, damage đỏ >= 100, tiếng headshot) cùng thời gian",
        "uncertain_events_kept": True,
        "workers": workers,
        # Signal ratios (ROI, icon x/y) are relative to this gameplay box.
        "content_box": (
            dict(zip(("x", "y", "width", "height"), content_box)) if content_box else None
        ),
        "ocr_neighbour_frame_step": neighbour_step,
        "suppressed_static_icon": {
            "count": suppressed,
            "positions": sorted([list(pos) for pos in static_icons]),
        },
    }


def main() -> int:
    args = parse_args()
    if args.sample_fps <= 0:
        print("--sample-fps phải lớn hơn 0", file=sys.stderr)
        return 2
    if args.workers < 1:
        print("--workers phải lớn hơn hoặc bằng 1", file=sys.stderr)
        return 2
    if not args.video.is_file():
        print(f"Không tìm thấy video: {args.video}", file=sys.stderr)
        return 2

    try:
        events, observability = detect_events(
            args.video,
            args.sample_fps,
            args.tesseract_cmd,
            args.layout,
            args.progress,
            args.workers,
        )
    except Exception as exc:  # noqa: BLE001 - CLI cần đưa mọi lỗi ra stderr.
        print(f"Lỗi detect: {exc}", file=sys.stderr)
        return 1

    print(
        json.dumps(
            {
                "video": str(args.video),
                "events": events,
                "observability": observability,
            },
            ensure_ascii=False,
        )
    )
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
