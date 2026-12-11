#!/usr/bin/env python3
"""Detect visible Free Fire kill-feed announcements with OCR."""

from __future__ import annotations

import argparse
import json
import re
import sys
from pathlib import Path
from typing import Any


EVENT_PATTERNS: tuple[tuple[str, re.Pattern[str]], ...] = (
    ("Headshot", re.compile(r"\bHEAD\s*SHOT\b")),
    ("Double", re.compile(r"\bDOUBLE\b")),
    ("Triple", re.compile(r"\bTRIPLE\b")),
)


def parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser(
        description="OCR góc phải phía trên video Free Fire để phát hiện kill-feed."
    )
    parser.add_argument("video", type=Path, help="Đường dẫn video đầu vào")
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
    return parser.parse_args()


def normalise_ocr_text(text: str) -> str:
    """Chuẩn hóa khoảng trắng để kết quả OCR ổn định khi dò từ khóa."""
    return " ".join(text.upper().split())


def find_events(text: str) -> list[str]:
    """Trả các nhãn sự kiện có mặt nguyên văn trong một kết quả OCR."""
    return [label for label, pattern in EVENT_PATTERNS if pattern.search(text)]


def detect_events(
    video_path: Path,
    sample_fps: float = 5.0,
    tesseract_cmd: str | None = None,
) -> list[dict[str, Any]]:
    """Đọc video và trả các sự kiện thực sự xuất hiện trong OCR.

    Một nhãn được ghi một lần trong mỗi khoảng quan sát liên tục để tránh lặp
    cùng một overlay ở nhiều frame. Thời điểm là thời điểm frame đầu tiên thấy nhãn.
    """
    try:
        import cv2
        import pytesseract
    except ImportError as exc:
        raise RuntimeError(
            "Thiếu dependency Python; hãy cài worker/requirements-detect.txt"
        ) from exc

    if tesseract_cmd:
        pytesseract.pytesseract.tesseract_cmd = tesseract_cmd

    capture = cv2.VideoCapture(str(video_path))
    if not capture.isOpened():
        raise RuntimeError(f"Không mở được video: {video_path}")

    fps = float(capture.get(cv2.CAP_PROP_FPS))
    if fps <= 0:
        capture.release()
        raise RuntimeError("Không đọc được FPS của video")

    frame_step = max(1, round(fps / sample_fps))
    events: list[dict[str, Any]] = []
    last_observed: dict[str, float] = {}
    frame_index = 0
    frames_read = 0

    try:
        while True:
            ok, frame = capture.read()
            if not ok:
                break
            frames_read += 1
            if frame_index % frame_step != 0:
                frame_index += 1
                continue

            height, width = frame.shape[:2]
            timestamp = frame_index / fps

            # Một số VOD hiển thị kill feed ở góc phải phía trên, còn video
            # 16:9 này hiển thị nó ở giữa-phía dưới. Quét cả hai vùng tương đối
            # để không phụ thuộc vào độ phân giải.
            crops = (
                frame[0 : int(height * 0.35), int(width * 0.55) : width],
                frame[
                    int(height * 0.60) : int(height * 0.90),
                    int(width * 0.20) : int(width * 0.85),
                ],
            )
            for crop in crops:
                raw_text = pytesseract.image_to_string(crop, config="--psm 6")
                text = normalise_ocr_text(raw_text)
                for label in find_events(text):
                    # Overlay thường còn trên màn hình nhiều frame. Cho phép ghi
                    # lại cùng nhãn sau khoảng trống đủ dài cho một sự kiện mới.
                    if timestamp - last_observed.get(label, float("-inf")) < 1.5:
                        last_observed[label] = timestamp
                        continue
                    events.append(
                        {
                            "event": label,
                            "observed_at_seconds": round(timestamp, 3),
                            "frame": frame_index,
                            "ocr_text": text,
                        }
                    )
                    last_observed[label] = timestamp
            frame_index += 1
        if frames_read == 0:
            raise RuntimeError("Không đọc được frame nào từ video")
    finally:
        capture.release()

    return events


def main() -> int:
    args = parse_args()
    if args.sample_fps <= 0:
        print("--sample-fps phải lớn hơn 0", file=sys.stderr)
        return 2
    if not args.video.is_file():
        print(f"Không tìm thấy video: {args.video}", file=sys.stderr)
        return 2

    try:
        events = detect_events(args.video, args.sample_fps, args.tesseract_cmd)
    except Exception as exc:  # noqa: BLE001 - CLI cần đưa mọi lỗi ra stderr.
        print(f"Lỗi detect: {exc}", file=sys.stderr)
        return 1

    print(json.dumps({"video": str(args.video), "events": events}, ensure_ascii=False))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
