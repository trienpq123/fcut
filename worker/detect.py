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
from collections import Counter
from pathlib import Path
from typing import Any


EVENT_PATTERNS: tuple[tuple[str, re.Pattern[str]], ...] = (
    ("Headshot", re.compile(r"\bHEAD\s*SHOT\b")),
    ("Head Reaper", re.compile(r"\bHEAD\s*REAPER\b")),
    # Some landscape HUDs expose the downed phase as kill-feed text rather
    # than the centered icon.  Keep this as a knock candidate only; it must
    # never promote a kill/headshot or receive a score by itself.
    # OCR may insert a few glyphs in the weapon/marker text (for example
    # ``knockgittown``); keep this permissive but require both anchors.
    ("Knock", re.compile(r"\bKNOCK\w{0,8}DOWN\b")),
    ("Double", re.compile(r"\bDOUBLE\b")),
    ("Triple", re.compile(r"\bTRIPLE\b")),
    ("Quadra", re.compile(r"\bQUADRA\b")),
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
# A real knock icon appears briefly; an icon-like HUD element (for example
# the orange score box) fires at the same spot all match long.
STATIC_ICON_MIN_HITS = 20
STATIC_ICON_HITS_PER_MINUTE = 2.0
AUDIO_SAMPLE_RATE = 16_000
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
    """Chuẩn hóa khoảng trắng để kết quả OCR ổn định khi dò từ khóa."""
    return " ".join(text.upper().split())


def find_events(text: str) -> list[str]:
    """Trả các nhãn sự kiện có mặt nguyên văn trong một kết quả OCR."""
    return [label for label, pattern in EVENT_PATTERNS if pattern.search(text)]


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


def knock_icon_signal(frame: Any, cv2: Any) -> dict[str, Any]:
    """Tìm cụm biểu tượng gục tương đối ở vùng giữa-phía trên.

    Đây là heuristic hình học/màu để tạo knock candidate, không phải bộ nhận
    dạng icon đã gán nhãn. Cần thấy cụm vàng có vùng trắng lân cận và nằm ở
    phần giữa-phía trên của ROI; màu đỏ riêng lẻ không được dùng làm icon.
    """
    height, width = frame.shape[:2]
    top, bottom = int(height * 0.05), int(height * 0.30)
    left, right = int(width * 0.25), int(width * 0.75)
    roi = frame[top:bottom, left:right]
    hsv = cv2.cvtColor(roi, cv2.COLOR_BGR2HSV)
    yellow = (
        (hsv[:, :, 0] >= 15)
        & (hsv[:, :, 0] <= 40)
        & (hsv[:, :, 1] >= 100)
        & (hsv[:, :, 2] >= 120)
    ).astype("uint8")
    count, labels, stats, _ = cv2.connectedComponentsWithStats(yellow, 8)
    candidates: list[dict[str, Any]] = []
    roi_area = max(1, roi.shape[0] * roi.shape[1])
    roi_width = max(1, roi.shape[1])
    roi_height = max(1, roi.shape[0])
    for index in range(1, count):
        x, y, box_width, box_height, area = stats[index]
        area_ratio = area / roi_area
        width_ratio = box_width / roi_width
        height_ratio = box_height / roi_height
        if not (
            0.002 <= area_ratio <= 0.03
            and 0.025 <= width_ratio <= 0.10
            and 0.08 <= height_ratio <= 0.35
            and 0.30 <= x / roi_width <= 0.70
            and 0.10 <= y / roi_height <= 0.70
        ):
            continue
        pad_x = max(1, int(box_width * 1.4))
        pad_y = max(1, int(box_height * 1.4))
        near = hsv[
            max(0, y - pad_y) : min(hsv.shape[0], y + box_height + pad_y),
            max(0, x - pad_x) : min(hsv.shape[1], x + box_width + pad_x),
        ]
        white_pixels = int(((near[:, :, 1] <= 90) & (near[:, :, 2] >= 170)).sum())
        white_ratio = white_pixels / max(1, near.shape[0] * near.shape[1])
        candidates.append(
            {
                "x_ratio": round((left + x) / width, 4),
                "y_ratio": round((top + y) / height, 4),
                "yellow_area": int(area),
                "yellow_area_ratio": round(area_ratio, 5),
                "white_nearby_ratio": round(white_ratio, 5),
            }
        )
    best = max(candidates, key=lambda item: item["white_nearby_ratio"], default=None)
    observed = best is not None and best["white_nearby_ratio"] >= 0.08
    return {
        "observed": observed,
        "candidate": best,
        "method": "heuristic cụm vàng + vùng trắng tương đối; chưa phải classifier icon",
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


def audio_transient(
    samples: Any | None,
    timestamp: float,
) -> dict[str, Any]:
    """Đo đỉnh năng lượng để tham khảo, không coi đó là tiếng headshot."""
    if samples is None:
        return {"available": False, "observed": False}

    import numpy as np

    center = int(timestamp * AUDIO_SAMPLE_RATE)
    short_radius = int(0.12 * AUDIO_SAMPLE_RATE)
    local_radius = int(1.0 * AUDIO_SAMPLE_RATE)
    start = max(0, center - short_radius)
    end = min(samples.size, center + short_radius)
    local_start = max(0, center - local_radius)
    local_end = min(samples.size, center + local_radius)
    short = samples[start:end].astype(np.float32)
    local = samples[local_start:local_end].astype(np.float32)
    if short.size == 0 or local.size == 0:
        return {"available": True, "observed": False, "reason": "Ngoài phạm vi audio"}

    short_rms = float(np.sqrt(np.mean(short * short)))
    local_rms = float(np.sqrt(np.mean(local * local)))
    ratio = short_rms / max(local_rms, 1.0)
    return {
        "available": True,
        "observed": False,
        "short_rms": round(short_rms, 1),
        "local_rms": round(local_rms, 1),
        "peak_ratio": round(ratio, 3),
        "method": (
            "transient năng lượng proxy; không tính vào 2/3 vì chưa có "
            "classifier tiếng headshot"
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
    knock_icons: list[dict[str, Any]] = []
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
        knock_icons.append({"frame": index, **knock_icon_signal(frame, cv2)})

    ocr_observed = any(candidate["event"] in item["labels"] for item in ocr_frames)
    damage_observed = any(item["observed"] for item in damage_signals)
    max_damage_ratio = max(
        (item["red_ratio_proxy"] for item in damage_signals),
        default=0.0,
    )
    damage_values = sorted(
        {value for item in damage_signals for value in item["damage_values"]}
    )
    knock_observed = any(item["observed"] for item in knock_icons)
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
        "knock_icon": {
            "observed": knock_observed,
            "frames": knock_icons,
            "method": "heuristic cụm vàng + vùng trắng; cần đối chiếu frame, không xác nhận headshot/kill",
        },
        "audio": audio,
    }
    evidence = [
        name
        for name, signal in signals.items()
        if name != "knock_icon" and signal.get("observed")
    ]
    if candidate["event"] == "Knock":
        # Icon + OCR number can locate a downed phase, but cannot establish
        # headshot or kill and must not be promoted by the old 2/3 rule.
        evidence = ["knock_icon"] if knock_observed else []
        status = "uncertain"
    else:
        status = "confirmed" if len(evidence) >= 2 else "uncertain"
    return {
        "event": candidate["event"],
        "classification": "knock_candidate" if candidate["event"] == "Knock" else "kill_feed_candidate",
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
            # Cheap geometry/color screening first; Tesseract and OCR damage
            # are reserved for frames that can plausibly contain an event.
            # These hints never become evidence by themselves.
            knock_hint = knock_icon_signal(frame, cv2)
            red_hint = red_damage_visual_hint(frame, cv2)
            if not (knock_hint["observed"] or red_hint["observed"]):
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
            # Keep a separate knock candidate when icon and an independent
            # red-number/shape hint overlap. Both remain uncertain and never
            # count as kill/2-of-3.
            damage = timed_ocr(metrics, red_damage_signal, frame, cv2, pytesseract) if knock_hint["observed"] else None
            if damage is not None and (damage["candidate_observed"] or damage["visual_hint"]):
                candidates.append(
                    {
                        "event": "Knock",
                        "timestamp": frame_index / fps,
                        "frame": frame_index,
                        "text": text,
                        "scan_ocr": (labels, text),
                        "scan_damage": damage,
                        "icon_pos": (
                            round(knock_hint["candidate"]["x_ratio"], 2),
                            round(knock_hint["candidate"]["y_ratio"], 2),
                        ),
                    }
                )
            frame_index += 1
    finally:
        capture.release()
    return {
        "candidates": candidates,
        "frames_read": frames_read,
        "end_frame": frame_index,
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
    frames_read = 0
    last_frame = 0
    scan_started = time.monotonic()
    emit("scan", scanned_seconds=0, total_seconds=total_seconds, scan_seconds=0)
    for result in run_jobs(scan_chunk, scan_jobs, workers):
        candidates.extend(result["candidates"])
        frames_read += result["frames_read"]
        last_frame = max(last_frame, result["end_frame"])
        add_metrics(result["metrics"])
        emit("scan", scanned_seconds=round(last_frame / fps, 1), total_seconds=total_seconds, scan_seconds=round(time.monotonic() - scan_started, 1))
    if frames_read == 0:
        raise RuntimeError("Không đọc được frame nào từ video")
    metrics["scan_seconds"] = round(time.monotonic() - scan_started, 1)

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

    # Drop knock candidates that keep firing at one spot: that is a static HUD
    # element, not a transient knock icon.  Kill-feed candidates are untouched.
    icon_hits = Counter(c["icon_pos"] for c in selected if c["event"] == "Knock" and "icon_pos" in c)
    icon_limit = max(STATIC_ICON_MIN_HITS, STATIC_ICON_HITS_PER_MINUTE * last_frame / fps / 60)
    static_icons = {pos for pos, hits in icon_hits.items() if hits > icon_limit}
    suppressed = sum(icon_hits[pos] for pos in static_icons)
    selected = [
        c for c in selected
        if not (c["event"] == "Knock" and c.get("icon_pos") in static_icons)
    ]
    neighbour_step = max(1, round(OCR_NEIGHBOUR_SECONDS * fps))

    confirm_jobs = [
        {
            **common,
            "candidate": candidate,
            "audio": audio_transient(audio_samples, candidate["timestamp"]),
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
        "audio_available": audio_samples is not None,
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
        "confirmation_rule": "confirmed khi ít nhất 2/3 tín hiệu cùng thời gian",
        "uncertain_events_kept": True,
        "workers": workers,
        # Signal ratios (ROI, icon x/y) are relative to this gameplay box.
        "content_box": (
            dict(zip(("x", "y", "width", "height"), content_box)) if content_box else None
        ),
        "ocr_neighbour_frame_step": neighbour_step,
        "suppressed_static_knock": {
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
