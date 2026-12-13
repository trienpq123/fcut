#!/usr/bin/env python3
"""Apply the small WBS 1.3 Giật Giật preset to one clip."""

from __future__ import annotations

import argparse
import json
import subprocess
import sys
import tempfile
import textwrap
from datetime import datetime, timezone
from pathlib import Path
from typing import Any


DEFAULT_ZOOM = 1.0
DEFAULT_CONTRAST = 1.15
FONT_FILE = "/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf"


def parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser(
        description="Áp dụng preset Giật Giật (zoom, tương phản, caption, audio)."
    )
    parser.add_argument("input", type=Path, help="Clip MP4/MOV đầu vào")
    parser.add_argument(
        "--output-dir",
        type=Path,
        default=None,
        help="Thư mục output mới; mặc định là clips/preset-giat-giat-<UTC>",
    )
    parser.add_argument("--zoom", type=float, default=DEFAULT_ZOOM)
    parser.add_argument("--no-zoom", action="store_true", help="Tắt zoom")
    parser.add_argument("--contrast", type=float, default=DEFAULT_CONTRAST)
    parser.add_argument("--no-contrast", action="store_true", help="Tắt tương phản")
    parser.add_argument("--caption", default=None, help="Caption Unicode vàng (mặc định tắt)")
    parser.add_argument("--no-caption", action="store_true", help="Tắt caption")
    parser.add_argument(
        "--caption-position",
        choices=("top", "center", "bottom"),
        default="bottom",
        help="Vị trí caption khi bật (mặc định: bottom để tránh HUD phía trên)",
    )
    parser.add_argument(
        "--layout",
        choices=("blur", "crop"),
        default="blur",
        help="Bố cục dọc: nền mờ giữ toàn khung hoặc crop trung tâm",
    )
    parser.add_argument(
        "--remove-pad-16x9",
        action="store_true",
        help="Cắt viền pad dọc để lấy vùng 16:9 trung tâm (chỉ bật khi đã xác nhận input là clip cut.py ngang)",
    )
    parser.add_argument("--music", type=Path, default=None, help="File nhạc do user cung cấp")
    parser.add_argument("--no-music", action="store_true", help="Tắt nhạc")
    parser.add_argument("--sfx", type=Path, default=None, help="File SFX do user cung cấp")
    parser.add_argument("--no-sfx", action="store_true", help="Tắt SFX")
    parser.add_argument("--sfx-at", type=float, default=0.0, help="Giây bắt đầu phát SFX (mặc định: 0)")
    parser.add_argument("--music-volume", type=float, default=0.22, help="Âm lượng nhạc, 0–2")
    parser.add_argument("--sfx-volume", type=float, default=0.45, help="Âm lượng SFX, 0–2")
    return parser.parse_args()


def run_tool(args: list[str], label: str) -> subprocess.CompletedProcess[bytes]:
    result = subprocess.run(args, capture_output=True, check=False)
    if result.returncode != 0:
        detail = result.stderr.decode(errors="replace").strip()
        raise RuntimeError(f"{label} thất bại: {detail or 'mã thoát khác 0'}")
    return result


def probe(input_path: Path) -> dict[str, Any]:
    result = run_tool(
        [
            "ffprobe",
            "-v",
            "error",
            "-show_entries",
            "format=duration:stream=index,codec_type,width,height",
            "-of",
            "json",
            str(input_path),
        ],
        "FFprobe đọc metadata",
    )
    try:
        metadata = json.loads(result.stdout.decode())
    except json.JSONDecodeError as exc:
        raise RuntimeError("FFprobe trả metadata không hợp lệ") from exc
    streams = metadata.get("streams", [])
    return {
        "duration": float(metadata.get("format", {}).get("duration", 0.0)),
        "has_audio": any(stream.get("codec_type") == "audio" for stream in streams),
        "streams": streams,
    }


def output_dir_for(input_path: Path, requested: Path | None) -> Path:
    if requested is None:
        stamp = datetime.now(timezone.utc).strftime("%Y%m%dT%H%M%SZ")
        requested = Path("clips") / f"preset-giat-giat-{input_path.stem}-{stamp}"
    requested.mkdir(parents=True, exist_ok=False)
    return requested


def validate_args(args: argparse.Namespace, metadata: dict[str, Any]) -> tuple[float, float]:
    if not args.input.is_file():
        raise ValueError(f"Không tìm thấy input: {args.input}")
    if args.zoom <= 0:
        raise ValueError("--zoom phải lớn hơn 0")
    if args.contrast <= 0:
        raise ValueError("--contrast phải lớn hơn 0")
    if args.music and args.no_music:
        raise ValueError("Không dùng đồng thời --music và --no-music")
    if args.sfx and args.no_sfx:
        raise ValueError("Không dùng đồng thời --sfx và --no-sfx")
    if args.music and not args.music.is_file():
        raise ValueError(f"Không tìm thấy file nhạc: {args.music}")
    if args.sfx and not args.sfx.is_file():
        raise ValueError(f"Không tìm thấy file SFX: {args.sfx}")
    if args.sfx_at < 0 or args.sfx_at >= metadata["duration"]:
        raise ValueError("--sfx-at phải nằm trong khoảng [0, duration)")
    if args.sfx_at and not args.sfx:
        raise ValueError("--sfx-at chỉ dùng được khi có --sfx")
    if not 0 <= args.music_volume <= 2:
        raise ValueError("--music-volume phải trong khoảng 0–2")
    if not 0 <= args.sfx_volume <= 2:
        raise ValueError("--sfx-volume phải trong khoảng 0–2")
    if metadata["duration"] <= 0:
        raise ValueError("Input có duration không hợp lệ")
    if args.no_caption and args.caption is not None:
        raise ValueError("Không dùng --caption cùng --no-caption")
    if args.caption is not None and len(args.caption) > 72:
        raise ValueError("Caption tối đa 72 ký tự để tránh che HUD; hãy rút gọn nội dung")
    return (
        1.0 if args.no_zoom else args.zoom,
        1.0 if args.no_contrast else args.contrast,
    )


def format_caption(caption: str) -> str:
    """Wrap a bounded Unicode caption into a small, readable safe area."""
    words = caption.strip().split()
    lines: list[str] = []
    current = ""
    for word in words:
        if len(word) > 24:
            if current:
                lines.append(current)
                current = ""
            lines.extend(textwrap.wrap(word, width=24, break_long_words=True, break_on_hyphens=False))
            continue
        candidate = word if not current else f"{current} {word}"
        if len(candidate) > 24:
            lines.append(current)
            current = word
        else:
            current = candidate
    if current:
        lines.append(current)
    if len(lines) > 3:
        raise ValueError("Caption dài quá vùng an toàn (tối đa 3 dòng)")
    return "\n".join(lines)


def build_video_filter(
    zoom: float,
    contrast: float,
    caption_file: Path | None,
    caption_position: str,
    layout: str,
    remove_pad_16x9: bool,
) -> str:
    """Build a vertical graph that keeps the full source in a blurred layout."""
    source = "[0:v]"
    if remove_pad_16x9:
        source += "crop=iw:floor(iw*9/16/2)*2:0:(ih-oh)/2,"
    if layout == "blur":
        background = (
            "[bg]scale=1080:1920:force_original_aspect_ratio=increase,"
            "crop=1080:1920,gblur=sigma=20[background]"
        )
        foreground = "[fg]"
    else:
        background = ""
        foreground = ""
    if zoom != 1.0 and layout == "blur":
        foreground += (
            f"scale=ceil(iw*{zoom}/2)*2:ceil(ih*{zoom}/2)*2,"
            f"crop=iw/{zoom}:ih/{zoom},"
        )
    if layout == "blur":
        foreground += (
            "scale=1080:1920:force_original_aspect_ratio=decrease,"
            "format=rgba,pad=1080:1920:(ow-iw)/2:(oh-ih)/2:color=black@0[foreground]"
        )
    if layout == "blur":
        composed = "[background][foreground]overlay=(W-w)/2:(H-h)/2[vbase]"
    else:
        crop_prefix = "[fg]"
        if zoom != 1.0:
            crop_prefix += (
                f"scale=ceil(iw*{zoom}/2)*2:ceil(ih*{zoom}/2)*2,"
                f"crop=iw/{zoom}:ih/{zoom},"
            )
        composed = crop_prefix + (
            "scale=1080:1920:force_original_aspect_ratio=increase,"
            "crop=1080:1920[vbase]"
        )
    tail = "[vbase]"
    if contrast != 1.0:
        tail += f"eq=contrast={contrast}:brightness=0"
    if caption_file is not None:
        if not Path(FONT_FILE).is_file():
            raise RuntimeError(f"Không tìm thấy font Unicode trong image: {FONT_FILE}")
        if caption_position == "center":
            y_position = "(h-text_h)/2"
        elif caption_position == "bottom":
            y_position = "h-text_h-h*0.08"
        else:
            y_position = "h*0.08"
        tail += (
            ",drawtext="
            f"fontfile={FONT_FILE}:textfile={caption_file}:fontcolor=yellow:"
            f"fontsize=min(h/28\\,w/18):x=(w-text_w)/2:y={y_position}:"
            "fix_bounds=1:box=1:boxcolor=black@0.45:boxborderw=12"
        )
    if tail == "[vbase]":
        tail += "null"
    tail += "[vout]"
    graph_parts = [source + "split=2[bg][fg]"] if layout == "blur" else [source + "null[fg]"]
    if background:
        graph_parts.append(background)
    if foreground:
        graph_parts.append(foreground)
    graph_parts.extend([composed, tail])
    return ";".join(graph_parts)


def render(args: argparse.Namespace, output: Path, metadata: dict[str, Any], zoom: float, contrast: float) -> None:
    music = None if args.no_music else args.music
    sfx = None if args.no_sfx else args.sfx
    external = [("music", music), ("sfx", sfx)]
    external = [(kind, path) for kind, path in external if path is not None]
    command = ["ffmpeg", "-hide_banner", "-loglevel", "error", "-i", str(args.input)]
    for kind, path in external:
        if kind == "music":
            command.extend(["-stream_loop", "-1"])
        command.extend(["-i", str(path)])
    with tempfile.TemporaryDirectory(prefix="preset-giat-giat-") as temp_dir:
        caption_file: Path | None = None
        if not args.no_caption and args.caption is not None:
            caption_file = Path(temp_dir) / "caption.txt"
            caption_file.write_text(format_caption(args.caption), encoding="utf-8")
        video_filter = build_video_filter(
            zoom,
            contrast,
            caption_file,
            args.caption_position,
            args.layout,
            args.remove_pad_16x9,
        )
        command.extend(["-filter_complex", video_filter, "-map", "[vout]"])

        if not external:
            if metadata["has_audio"]:
                command.extend(["-map", "0:a:0?", "-c:a", "aac"])
            else:
                command.extend(["-an"])
        else:
            # Music is looped and trimmed to clip duration; SFX is delayed
            # once, never looped. The game stream is always the first mix
            # input when present, so it defines the output duration.
            audio_filters: list[str] = []
            mix_inputs: list[str] = []
            if metadata["has_audio"]:
                audio_filters.append(
                    f"[0:a:0]aresample=async=1:first_pts=0,atrim=duration={metadata['duration']}[game]"
                )
                mix_inputs.append("[game]")
            for index, (kind, _) in enumerate(external, start=1):
                if kind == "music":
                    audio_filters.append(
                        f"[{index}:a]volume={args.music_volume},atrim=duration={metadata['duration']}[music]"
                    )
                    mix_inputs.append("[music]")
                else:
                    delay_ms = round(args.sfx_at * 1000)
                    audio_filters.append(
                        f"[{index}:a]volume={args.sfx_volume},adelay={delay_ms}:all=1,"
                        f"atrim=duration={metadata['duration']},apad=whole_dur={metadata['duration']}[sfx]"
                    )
                    mix_inputs.append("[sfx]")
            if len(mix_inputs) == 1:
                audio_filters.append(f"{mix_inputs[0]}anull[aout]")
            else:
                audio_filters.append(
                    "".join(mix_inputs)
                    + f"amix=inputs={len(mix_inputs)}:duration=first:dropout_transition=2[aout]"
                )
            command.extend(["-filter_complex", ";".join(audio_filters), "-map", "[aout]", "-c:a", "aac"])

        command.extend(["-c:v", "libx264", "-pix_fmt", "yuv420p", "-movflags", "+faststart", "-t", str(metadata["duration"]), str(output)])
        run_tool(command, f"FFmpeg preset {output.name}")


def process(args: argparse.Namespace) -> dict[str, Any]:
    metadata = probe(args.input)
    zoom, contrast = validate_args(args, metadata)
    output_dir = output_dir_for(args.input, args.output_dir)
    output = output_dir / f"{args.input.stem}-giat-giat.mp4"
    render(args, output, metadata, zoom, contrast)
    return {
        "input": str(args.input),
        "output": str(output),
        "preset": "giat-giat",
        "options": {
            "zoom": zoom,
            "contrast": contrast,
            "caption": None if args.no_caption else args.caption,
            "caption_position": args.caption_position,
            "layout": args.layout,
            "remove_pad_16x9": args.remove_pad_16x9,
            "music": None if args.no_music else (str(args.music) if args.music else None),
            "sfx": None if args.no_sfx else (str(args.sfx) if args.sfx else None),
            "sfx_at": None if args.no_sfx or args.sfx is None else args.sfx_at,
            "music_volume": None if args.no_music or args.music is None else args.music_volume,
            "sfx_volume": None if args.no_sfx or args.sfx is None else args.sfx_volume,
        },
        "input_has_audio": metadata["has_audio"],
        "limitations": [
            "Zoom crop trung tâm có thể che HUD ở mép; cần xem lại clip thực tế.",
            "Nhạc/SFX chỉ được trộn khi user cung cấp file và tự chịu trách nhiệm quyền sử dụng.",
            "Preset không suy ra nhãn Headshot, 1v4 hoặc thắng round.",
        ],
    }


def main() -> int:
    args = parse_args()
    try:
        result = process(args)
    except Exception as exc:  # noqa: BLE001 - CLI phải báo lỗi ở stderr.
        print(f"Lỗi preset: {exc}", file=sys.stderr)
        return 1
    print(json.dumps(result, ensure_ascii=False))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
