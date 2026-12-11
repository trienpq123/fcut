#!/usr/bin/env python3
"""Score detector candidates and render reviewable vertical clips with FFmpeg."""

from __future__ import annotations

import argparse
import json
import subprocess
import sys
from dataclasses import dataclass
from datetime import datetime, timezone
from pathlib import Path
from typing import Any


EVENT_SCORES = {
    "Quadra": 40,
    "Triple": 30,
    "Double": 20,
    "Headshot": 15,
    "Head Reaper": 15,
    "Knock": 0,
}
PRE_SECONDS = 3.0
POST_SECONDS = 2.0
OUTPUT_WIDTH = 1080
OUTPUT_HEIGHT = 1920


@dataclass(frozen=True)
class ScoredEvent:
    event: str
    observed_at_seconds: float
    score: float
    status: str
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


def load_events(path: Path) -> list[dict[str, Any]]:
    try:
        payload = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, json.JSONDecodeError) as exc:
        raise ValueError(f"Không đọc được events JSON {path}: {exc}") from exc
    events = payload.get("events") if isinstance(payload, dict) else payload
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
    return valid


def score_event(event: dict[str, Any]) -> ScoredEvent:
    name = str(event.get("event", "Unknown"))
    status = str(event.get("status", "uncertain"))
    base_score = float(EVENT_SCORES.get(name, 0))
    # Uncertain detector candidates remain useful for review but never receive
    # the full score of an event that passed the detector heuristic.
    score = base_score if status == "confirmed" else base_score * 0.5
    evidence = tuple(str(item) for item in event.get("evidence", []))
    confidence = "heuristic" if status == "confirmed" else "review_required"
    if name == "Knock":
        confidence = "review_required"
    return ScoredEvent(
        event=name,
        observed_at_seconds=float(event["observed_at_seconds"]),
        score=score,
        status=status,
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
        if groups and start <= groups[-1].end:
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


def render_clip(video: Path, output: Path, group: ClipGroup) -> None:
    duration = group.end - group.start
    filter_graph = (
        f"scale={OUTPUT_WIDTH}:{OUTPUT_HEIGHT}:force_original_aspect_ratio=decrease,"
        f"pad={OUTPUT_WIDTH}:{OUTPUT_HEIGHT}:(ow-iw)/2:(oh-ih)/2:color=black,setsar=1"
    )
    run_tool(
        [
            "ffmpeg",
            "-hide_banner",
            "-loglevel",
            "error",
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
            "-pix_fmt",
            "yuv420p",
            "-c:a",
            "aac",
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
) -> dict[str, Any]:
    clips = []
    for group, path in zip(groups, clip_paths, strict=True):
        clips.append(
            {
                "path": str(path),
                "start_seconds": round(group.start, 3),
                "end_seconds": round(group.end, 3),
                "duration_seconds": round(group.end - group.start, 3),
                "score": max((event.score for event in group.events), default=0),
                "review_required": any(
                    event.confidence == "review_required" for event in group.events
                ),
                "events": [
                    {
                        "event": event.event,
                        "observed_at_seconds": event.observed_at_seconds,
                        "score": event.score,
                        "status": event.status,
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
        "interval_rule": {"pre_seconds": pre_seconds, "post_seconds": post_seconds},
        "target_resolution": [OUTPUT_WIDTH, OUTPUT_HEIGHT],
        "clips": clips,
        "limitations": [
            "Không tự suy ra 1v4, thắng round, headshot hay crop an toàn từ candidate uncertain.",
            "Scale + pad giữ toàn khung hình nhưng có thể có viền đen; chưa có tracking scope/kill feed.",
        ],
    }


def process(args: argparse.Namespace) -> dict[str, Any]:
    if not args.video.is_file():
        raise ValueError(f"Không tìm thấy video: {args.video}")
    if not args.events_json.is_file():
        raise ValueError(f"Không tìm thấy events JSON: {args.events_json}")
    if args.pre_seconds < 0 or args.post_seconds < 0:
        raise ValueError("--pre-seconds và --post-seconds không được âm")
    events = [score_event(item) for item in load_events(args.events_json)]
    duration = read_duration(args.video)
    output_dir = safe_output_dir(args.video, args.output_dir)
    groups = group_intervals(events, duration, args.pre_seconds, args.post_seconds)
    clip_paths: list[Path] = []
    for index, group in enumerate(groups, start=1):
        uncertain = any(event.confidence == "review_required" for event in group.events)
        marker = "review" if uncertain else "heuristic"
        event_names = "-".join(sorted({event.event.lower().replace(" ", "-") for event in group.events}))
        path = output_dir / f"clip-{index:02d}-{marker}-{event_names}.mp4"
        render_clip(args.video, path, group)
        clip_paths.append(path)
    manifest = build_manifest(
        args.video,
        duration,
        output_dir,
        groups,
        clip_paths,
        args.pre_seconds,
        args.post_seconds,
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
