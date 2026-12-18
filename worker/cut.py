#!/usr/bin/env python3
"""Score detector candidates and render reviewable vertical clips with FFmpeg."""

from __future__ import annotations

import argparse
import json
import math
import os
import subprocess
import sys
from dataclasses import dataclass
from datetime import datetime, timezone
from pathlib import Path
from typing import Any


# Only these two numeric values are explicitly present in WBS 1.2. Other
# detector labels remain useful for review but must not receive invented scores.
EVENT_SCORES = {"Triple": 30.0, "Headshot": 15.0}
PRE_SECONDS = 3.0
POST_SECONDS = 2.0
# Phase1-Bo-Sung-Rule: moments less than 3s apart become one clip.
MERGE_GAP_SECONDS = 3.0
# Phase1-Bo-Sung-Rule: a single clip should be 5-30s; report, do not force.
CLIP_MIN_SECONDS = 5.0
CLIP_MAX_SECONDS = 30.0
# Clip-worthiness ranks combined signals (see event_tier).  Icon-only kills
# become review clips; sound-only or knock-only candidates never create a clip.
TIER_ORDER = {"confirmed": 0, "likely": 1, "review": 2}
# A HUD icon should stay in roughly the same position between nearby frames.
ICON_POSITION_TOLERANCE = 0.01
OUTPUT_WIDTH = 1080
OUTPUT_HEIGHT = 1920


@dataclass(frozen=True)
class ScoredEvent:
    event: str
    observed_at_seconds: float
    score: float | None
    status: str
    tier: str | None
    confidence: str
    evidence: tuple[str, ...]
    source: dict[str, Any]


@dataclass
class ClipGroup:
    start: float
    end: float
    events: list[ScoredEvent]


def parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser(
        description="Chấm điểm candidate detector và cắt clip dọc bằng FFmpeg."
    )
    parser.add_argument("video", type=Path, help="Đường dẫn VOD đầu vào")
    parser.add_argument(
        "--events-json",
        type=Path,
        required=True,
        help="JSON stdout của worker/detect.py (file có trường events)",
    )
    parser.add_argument(
        "--output-dir",
        type=Path,
        default=None,
        help="Thư mục output mới; mặc định tạo thư mục riêng dưới clips/",
    )
    parser.add_argument(
        "--pre-seconds",
        type=float,
        default=PRE_SECONDS,
        help="Số giây lấy trước mốc (mặc định: 3)",
    )
    parser.add_argument(
        "--post-seconds",
        type=float,
        default=POST_SECONDS,
        help="Số giây lấy sau mốc (mặc định: 2)",
    )
    return parser.parse_args()


def load_events(path: Path) -> tuple[list[dict[str, Any]], str | None, dict[str, Any]]:
    try:
        payload = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, json.JSONDecodeError) as exc:
        raise ValueError(f"Không đọc được events JSON {path}: {exc}") from exc
    source_video: str | None = None
    observability: dict[str, Any] = {}
    if isinstance(payload, dict):
        if isinstance(payload.get("observability"), dict):
            observability = payload["observability"]
        if "video" in payload:
            if not isinstance(payload["video"], str) or not payload["video"].strip():
                raise ValueError("trường video trong events JSON phải là đường dẫn không rỗng")
            source_video = payload["video"]
        events = payload.get("events")
    else:
        events = payload
    if not isinstance(events, list):
        raise ValueError("events JSON phải là mảng hoặc object có trường events")
    valid: list[dict[str, Any]] = []
    for index, event in enumerate(events):
        if not isinstance(event, dict):
            raise ValueError(f"events[{index}] không phải object")
        try:
            timestamp = float(event["observed_at_seconds"])
        except (KeyError, TypeError, ValueError) as exc:
            raise ValueError(
                f"events[{index}] thiếu observed_at_seconds hợp lệ"
            ) from exc
        if timestamp < 0:
            raise ValueError(f"events[{index}] có timestamp âm")
        valid.append(event)
    return valid, source_video, observability


def paths_refer_to_same_file(video: Path, source: str, events_json: Path) -> bool:
    """Compare absolute/symlink-normalized paths without rejecting equivalent forms."""
    input_path = video.resolve(strict=False)
    source_path = Path(source)
    candidates = [source_path]
    if not source_path.is_absolute():
        candidates.extend((Path.cwd() / source_path, events_json.parent / source_path))
    resolved = {candidate.resolve(strict=False) for candidate in candidates}
    if input_path in resolved:
        return True
    # Same-file handles bind-mounted/symlinked paths when both exist in the
    # current runtime, while retaining the normalized-path fallback above.
    for candidate in candidates:
        try:
            if candidate.exists() and video.exists() and os.path.samefile(candidate, video):
                return True
        except OSError:
            continue
    return False


def validate_source_video(video: Path, source: str | None, events_json: Path) -> None:
    if source is not None and not paths_refer_to_same_file(video, source, events_json):
        raise ValueError(
            "events JSON thuộc video khác: "
            f"JSON video={source!r}, input={str(video)!r}"
        )


def icon_moves_between_frames(event: dict[str, Any]) -> bool:
    """Reject an icon-only match when all observed positions move with the scene."""
    frames = event.get("signals", {}).get("kill_icon", {}).get("frames", [])
    positions = [
        (frame["x_ratio"], frame["y_ratio"])
        for frame in frames
        if frame.get("observed")
        and isinstance(frame.get("x_ratio"), (int, float))
        and isinstance(frame.get("y_ratio"), (int, float))
    ]
    if len(positions) < 2:
        return False
    return all(
        math.dist(first, second) > ICON_POSITION_TOLERANCE
        for index, first in enumerate(positions)
        for second in positions[index + 1:]
    )


def event_tier(event: dict[str, Any], status: str, evidence: tuple[str, ...]) -> str | None:
    """Gộp nhiều tín hiệu thành mức tin cậy để chọn clip.

    - confirmed: detector đã thấy >= 2/3 tín hiệu (rule D1), gồm cả cặp
      không phụ thuộc ngôn ngữ: tiếng headshot + số damage đỏ >= 100.
    - likely: kill feed OCR đọc được trên >= 2/3 frame (D7) hoặc kèm số damage đỏ.
    - review: kill feed OCR chỉ đọc được 1 frame, hoặc chỉ thấy icon hạ gục
      nhưng vị trí không dịch chuyển rõ theo cảnh.
    - None: Knock, chỉ có tiếng, hoặc icon đơn lẻ dịch chuyển không ổn định.
    """
    name = str(event.get("event", ""))
    if status == "confirmed" and name != "Knock":
        return "confirmed"
    if name == "Knock":
        return None
    if "ocr" not in evidence:
        if "kill_icon" not in evidence:
            return None
        if len(evidence) == 1 and icon_moves_between_frames(event):
            return None
        return "review"
    frames = event.get("signals", {}).get("ocr", {}).get("frames", [])
    ocr_frames = sum(1 for frame in frames if name in frame.get("labels", []))
    if ocr_frames >= 2 or "damage_red_candidate" in event.get("hints", []):
        return "likely"
    return "review"


def score_event(event: dict[str, Any]) -> ScoredEvent:
    name = str(event.get("event", "Unknown"))
    status = str(event.get("status", "uncertain"))
    base_score = EVENT_SCORES.get(name)
    # Uncertain candidates and labels without an explicit WBS score stay null;
    # they remain reviewable but are never converted into invented numbers.
    score = base_score if status == "confirmed" and base_score is not None else None
    evidence = tuple(str(item) for item in event.get("evidence", []))
    confidence = "heuristic" if score is not None else "review_required"
    return ScoredEvent(
        event=name,
        observed_at_seconds=float(event["observed_at_seconds"]),
        score=score,
        status=status,
        tier=event_tier(event, status, evidence),
        confidence=confidence,
        evidence=evidence,
        source=event,
    )


def group_intervals(
    events: list[ScoredEvent], duration: float, pre_seconds: float, post_seconds: float
) -> list[ClipGroup]:
    groups: list[ClipGroup] = []
    for event in sorted(events, key=lambda item: item.observed_at_seconds):
        start = max(0.0, event.observed_at_seconds - pre_seconds)
        end = min(duration, event.observed_at_seconds + post_seconds)
        previous_event = groups[-1].events[-1] if groups else None
        if (
            previous_event is not None
            and event.observed_at_seconds - previous_event.observed_at_seconds
            < MERGE_GAP_SECONDS
        ):
            groups[-1].end = max(groups[-1].end, end)
            groups[-1].events.append(event)
        else:
            groups.append(ClipGroup(start=start, end=end, events=[event]))
    return groups


def run_tool(args: list[str], label: str) -> subprocess.CompletedProcess[bytes]:
    result = subprocess.run(args, capture_output=True, check=False)
    if result.returncode != 0:
        detail = result.stderr.decode(errors="replace").strip()
        raise RuntimeError(f"{label} thất bại: {detail or 'mã thoát khác 0'}")
    return result


def read_duration(video: Path) -> float:
    result = run_tool(
        [
            "ffprobe",
            "-v",
            "error",
            "-show_entries",
            "format=duration",
            "-of",
            "default=noprint_wrappers=1:nokey=1",
            str(video),
        ],
        "FFprobe đọc duration",
    )
    try:
        duration = float(result.stdout.decode().strip())
    except ValueError as exc:
        raise RuntimeError("FFprobe trả duration không hợp lệ") from exc
    if duration <= 0:
        raise RuntimeError("Video có duration không hợp lệ")
    return duration


def safe_output_dir(video: Path, requested: Path | None) -> Path:
    if requested is None:
        stamp = datetime.now(timezone.utc).strftime("%Y%m%dT%H%M%SZ")
        requested = Path("clips") / f"{video.stem}-cut-{stamp}"
    requested.mkdir(parents=True, exist_ok=False)
    return requested


def content_crop_filter(observability: dict[str, Any]) -> str:
    """Bỏ viền đen/overlay streamer theo vùng gameplay detector đã tìm."""
    box = observability.get("content_box")
    if not isinstance(box, dict):
        return ""
    try:
        x, y, w, h = (int(box[key]) for key in ("x", "y", "width", "height"))
    except (KeyError, TypeError, ValueError):
        return ""
    if w <= 0 or h <= 0 or x < 0 or y < 0:
        return ""
    return f"crop={w}:{h}:{x}:{y},"


def group_tier(group: ClipGroup) -> str:
    return min((event.tier for event in group.events if event.tier), key=TIER_ORDER.__getitem__)


def render_clip(video: Path, output: Path, group: ClipGroup, crop: str = "") -> None:
    duration = group.end - group.start
    filter_graph = (
        f"{crop}scale={OUTPUT_WIDTH}:{OUTPUT_HEIGHT}:force_original_aspect_ratio=decrease,"
        f"pad={OUTPUT_WIDTH}:{OUTPUT_HEIGHT}:(ow-iw)/2:(oh-ih)/2:color=black,setsar=1"
    )
    run_tool(
        [
            "ffmpeg",
            "-hide_banner",
            "-loglevel",
            "error",
            # Seek before opening the input: FFmpeg jumps near the keyframe
            # instead of decoding the whole VOD up to the clip.  Because the
            # clip is re-encoded, the cut point remains frame accurate.
            "-ss",
            f"{group.start:.3f}",
            "-i",
            str(video),
            "-t",
            f"{duration:.3f}",
            "-vf",
            filter_graph,
            "-c:v",
            "libx264",
            "-preset",
            "veryfast",
            "-pix_fmt",
            "yuv420p",
            "-c:a",
            "aac",
            "-avoid_negative_ts",
            "make_zero",
            "-movflags",
            "+faststart",
            str(output),
        ],
        f"FFmpeg cắt {output.name}",
    )


def build_manifest(
    video: Path,
    duration: float,
    output_dir: Path,
    groups: list[ClipGroup],
    clip_paths: list[Path],
    pre_seconds: float,
    post_seconds: float,
    skipped: dict[str, int],
    crop: str,
) -> dict[str, Any]:
    clips = []
    for group, path in zip(groups, clip_paths, strict=True):
        clips.append(
            {
                "path": str(path),
                "start_seconds": round(group.start, 3),
                "end_seconds": round(group.end, 3),
                "duration_seconds": round(group.end - group.start, 3),
                "score": max(
                    (event.score for event in group.events if event.score is not None),
                    default=None,
                ),
                "review_required": any(
                    event.score is None for event in group.events
                ),
                "tier": group_tier(group),
                "duration_warning": (
                    f"dưới {CLIP_MIN_SECONDS:g}s"
                    if group.end - group.start < CLIP_MIN_SECONDS
                    else f"trên {CLIP_MAX_SECONDS:g}s"
                    if group.end - group.start > CLIP_MAX_SECONDS
                    else None
                ),
                "events": [
                    {
                        "event": event.event,
                        "observed_at_seconds": event.observed_at_seconds,
                        "score": event.score,
                        "status": event.status,
                        "tier": event.tier,
                        "confidence": event.confidence,
                        "evidence": list(event.evidence),
                    }
                    for event in group.events
                ],
            }
        )
    return {
        "video": str(video),
        "output_dir": str(output_dir),
        "duration_seconds": round(duration, 3),
        "interval_rule": {
            "pre_seconds": pre_seconds,
            "post_seconds": post_seconds,
            "merge_when_event_gap_seconds_less_than": MERGE_GAP_SECONDS,
        },
        "target_resolution": [OUTPUT_WIDTH, OUTPUT_HEIGHT],
        "content_crop": crop.rstrip(",") or None,
        "selection_rule": (
            "Cắt event confirmed 2/3, có kill feed OCR, hoặc chỉ có icon hạ gục (tier review); "
            "tier confirmed > likely (OCR >= 2/3 frame hoặc kèm số đỏ) > review (OCR 1 frame hoặc chỉ icon). "
            "Candidate chỉ có tiếng, Knock hoặc chỉ có icon dịch chuyển giữa các frame không tạo clip."
        ),
        "skipped_events": skipped,
        "clips": clips,
        "limitations": [
            "Không tự suy ra 1v4, thắng round, headshot hay crop an toàn từ candidate uncertain.",
            "Scale + pad giữ toàn vùng gameplay nhưng có thể có viền đen; chưa có tracking scope/kill feed.",
            "Kill feed OCR chỉ khớp từ khóa trong worker/killfeed_terms.json; ngôn ngữ chưa có từ khóa chỉ dựa vào cặp tiếng headshot + damage đỏ.",
        ],
    }


def process(args: argparse.Namespace) -> dict[str, Any]:
    if not args.video.is_file():
        raise ValueError(f"Không tìm thấy video: {args.video}")
    if not args.events_json.is_file():
        raise ValueError(f"Không tìm thấy events JSON: {args.events_json}")
    if args.pre_seconds < 0 or args.post_seconds < 0:
        raise ValueError("--pre-seconds và --post-seconds không được âm")
    raw_events, source_video, observability = load_events(args.events_json)
    validate_source_video(args.video, source_video, args.events_json)
    scored = [score_event(item) for item in raw_events]
    events = [event for event in scored if event.tier is not None]
    skipped = {
        "knock": sum(1 for e in scored if e.tier is None and e.event == "Knock"),
        "single_signal": sum(1 for e in scored if e.tier is None and e.event != "Knock"),
    }
    crop = content_crop_filter(observability)
    duration = read_duration(args.video)
    output_dir = safe_output_dir(args.video, args.output_dir)
    groups = group_intervals(events, duration, args.pre_seconds, args.post_seconds)
    clip_paths: list[Path] = []
    for index, group in enumerate(groups, start=1):
        event_names = "-".join(sorted({event.event.lower().replace(" ", "-") for event in group.events}))
        path = output_dir / f"clip-{index:02d}-{group_tier(group)}-{event_names}.mp4"
        render_clip(args.video, path, group, crop)
        clip_paths.append(path)
    manifest = build_manifest(
        args.video,
        duration,
        output_dir,
        groups,
        clip_paths,
        args.pre_seconds,
        args.post_seconds,
        skipped,
        crop,
    )
    (output_dir / "manifest.json").write_text(
        json.dumps(manifest, ensure_ascii=False, indent=2) + "\n", encoding="utf-8"
    )
    return manifest


def main() -> int:
    args = parse_args()
    try:
        result = process(args)
    except Exception as exc:  # noqa: BLE001 - CLI đưa lỗi ra stderr.
        print(f"Lỗi cut: {exc}", file=sys.stderr)
        return 1
    print(json.dumps(result, ensure_ascii=False))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
