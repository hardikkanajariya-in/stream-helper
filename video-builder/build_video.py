#!/usr/bin/env python3
"""
Auto Video Builder for Windows / Linux
-------------------------------------
Folder structure:

root/
  build_video.py
  images/
    image1.jpg
    image2.png
  audio/
    music1.mp3
    music2.wav
  overlays/
    overlay1.png
    overlay2.png
  output/
    final_video.mp4

What it does:
- Combines all audio files into one full audio track.
- Video length becomes equal to total audio length.
- Images are stretched as slideshow according to audio duration.
- Overlay PNGs are animated with heartbeat / pulse effect.
- Exports final MP4 video.

Requirements:
- Python 3
- FFmpeg installed and available in PATH
"""

import json
import math
import os
import random
import shutil
import subprocess
import sys
from pathlib import Path
import time 

# =========================
# CONFIG - EDIT ONLY THIS
# =========================

ROOT_DIR = Path(__file__).resolve().parent

IMAGES_DIR = ROOT_DIR / "images"
AUDIO_DIR = ROOT_DIR / "audio"
OVERLAYS_DIR = ROOT_DIR / "overlays"
OUTPUT_DIR = ROOT_DIR / "output"
TEMP_DIR = ROOT_DIR / "_temp"

OUTPUT_FILE = OUTPUT_DIR / "final_video.mp4"

# YouTube landscape stream
WIDTH = 1920
HEIGHT = 1080

# Use 1080 x 1920 for Shorts/vertical:
# WIDTH = 1080
# HEIGHT = 1920

FPS = 30

# Image behavior
IMAGE_TRANSITION_SECONDS = 0.75
IMAGE_MIN_SECONDS = 5
IMAGE_MAX_SECONDS = 9
IMAGE_ZOOM_ENABLED = True
SECONDS_PER_IMAGE = 18

# Overlay behavior
OVERLAY_ENABLED = True
OVERLAY_MAX_WIDTH_RATIO = 0.28
OVERLAY_POSITION = "bottom_right"  # top_left, top_right, bottom_left, bottom_right, center
OVERLAY_MARGIN = 60
HEARTBEAT_ENABLED = True
HEARTBEAT_STRENGTH = 0.055
HEARTBEAT_SPEED = 1.8

# Export quality
VIDEO_BITRATE = "8000k"
AUDIO_BITRATE = "192k"
PRESET = "medium"

# Supported files
IMAGE_EXTS = {".jpg", ".jpeg", ".png", ".webp"}
AUDIO_EXTS = {".mp3", ".wav", ".aac", ".m4a", ".flac", ".ogg"}
OVERLAY_EXTS = {".png", ".webp"}


# =========================
# HELPERS
# =========================

def run(cmd, check=True):
    print("\n$ " + " ".join(str(c) for c in cmd))
    process = subprocess.run(cmd, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True)
    print(process.stdout)
    if check and process.returncode != 0:
        raise RuntimeError(f"Command failed: {' '.join(str(c) for c in cmd)}")
    return process.stdout

def progress_bar(percent, width=28):
    percent = max(0, min(100, percent))
    filled = int(width * percent / 100)
    return "[" + "#" * filled + "-" * (width - filled) + "]"


def run_ffmpeg_progress(cmd, total_duration, label):
    if cmd[0].lower() != "ffmpeg":
        raise ValueError("run_ffmpeg_progress expects an ffmpeg command")

    progress_cmd = [
        cmd[0],
        "-hide_banner",
        "-nostats",
        "-progress", "pipe:1",
    ] + cmd[1:]

    print("\n$ " + " ".join(str(c) for c in progress_cmd))

    start = time.time()
    last_percent = -1

    process = subprocess.Popen(
        progress_cmd,
        stdout=subprocess.PIPE,
        stderr=subprocess.STDOUT,
        text=True,
        universal_newlines=True,
        bufsize=1
    )

    assert process.stdout is not None

    for line in process.stdout:
        line = line.strip()

        if line.startswith("out_time_ms="):
            try:
                out_time_ms = int(line.split("=", 1)[1])
                done_seconds = out_time_ms / 1_000_000
                percent = min(100, (done_seconds / max(1, total_duration)) * 100)

                elapsed = max(0.1, time.time() - start)

                if percent > 0:
                    eta = elapsed * (100 - percent) / percent
                else:
                    eta = 0

                if int(percent) != int(last_percent):
                    last_percent = percent
                    print(
                        f"\r{label} {progress_bar(percent)} "
                        f"{percent:5.1f}% | ETA {eta/60:5.1f} min",
                        end="",
                        flush=True
                    )
            except Exception:
                pass

        elif line.startswith("progress=end"):
            print(f"\r{label} {progress_bar(100)} 100.0% | Done          ")

    rc = process.wait()

    if rc != 0:
        print()
        raise RuntimeError(f"FFmpeg command failed with exit code {rc}")


def require_ffmpeg():
    if not shutil.which("ffmpeg") or not shutil.which("ffprobe"):
        print("ERROR: FFmpeg not found in PATH.")
        print("Install FFmpeg and add it to PATH, then run this script again.")
        sys.exit(1)


def ensure_dirs():
    for d in [IMAGES_DIR, AUDIO_DIR, OVERLAYS_DIR, OUTPUT_DIR, TEMP_DIR]:
        d.mkdir(parents=True, exist_ok=True)


def list_files(folder, exts):
    return sorted([p for p in folder.iterdir() if p.is_file() and p.suffix.lower() in exts])


def ffprobe_duration(file_path):
    cmd = [
        "ffprobe",
        "-v", "error",
        "-show_entries", "format=duration",
        "-of", "json",
        str(file_path)
    ]
    out = subprocess.check_output(cmd, text=True)
    data = json.loads(out)
    return float(data["format"]["duration"])


def escape_concat_path(path):
    # FFmpeg concat demuxer path escaping
    return str(path.resolve()).replace("\\", "/")


def position_expr(position, margin):
    if position == "top_left":
        return f"{margin}", f"{margin}"
    if position == "top_right":
        return f"W-w-{margin}", f"{margin}"
    if position == "bottom_left":
        return f"{margin}", f"H-h-{margin}"
    if position == "bottom_right":
        return f"W-w-{margin}", f"H-h-{margin}"
    if position == "center":
        return "(W-w)/2", "(H-h)/2"
    return f"W-w-{margin}", f"H-h-{margin}"


# =========================
# BUILD STEPS
# =========================

def build_audio(audio_files):
    print("\n=== Building audio track ===")

    normalized = []
    for idx, audio in enumerate(audio_files, start=1):
        out = TEMP_DIR / f"audio_{idx:03d}.wav"
        run([
            "ffmpeg", "-y",
            "-i", str(audio),
            "-vn",
            "-ac", "2",
            "-ar", "44100",
            "-c:a", "pcm_s16le",
            str(out)
        ])
        normalized.append(out)

    concat_file = TEMP_DIR / "audio_concat.txt"
    with concat_file.open("w", encoding="utf-8") as f:
        for item in normalized:
            f.write(f"file '{escape_concat_path(item)}'\n")

    final_audio = TEMP_DIR / "final_audio.m4a"
    run([
        "ffmpeg", "-y",
        "-f", "concat",
        "-safe", "0",
        "-i", str(concat_file),
        "-c:a", "aac",
        "-b:a", AUDIO_BITRATE,
        str(final_audio)
    ])

    duration = ffprobe_duration(final_audio)
    print(f"Total audio duration: {duration:.2f} seconds")
    return final_audio, duration


def make_image_segment(image_path, segment_path, duration):
    frames = max(1, int(duration * FPS))

    if IMAGE_ZOOM_ENABLED:
        vf = (
            f"scale={WIDTH}:{HEIGHT}:force_original_aspect_ratio=increase,"
            f"crop={WIDTH}:{HEIGHT},"
            f"zoompan=z='1+(0.04)*on/{frames}':"
            f"d={frames}:s={WIDTH}x{HEIGHT}:fps={FPS},"
            "format=yuv420p"
        )
    else:
        vf = (
            f"scale={WIDTH}:{HEIGHT}:force_original_aspect_ratio=increase,"
            f"crop={WIDTH}:{HEIGHT},"
            "format=yuv420p"
        )

    run_ffmpeg_progress([
        "ffmpeg", "-y",
        "-loop", "1",
        "-i", str(image_path),
        "-t", str(duration),
        "-vf", vf,
        "-r", str(FPS),
        "-c:v", "libx264",
        "-preset", "veryfast",
        "-b:v", VIDEO_BITRATE,
        "-pix_fmt", "yuv420p",
        str(segment_path)
    ], duration, f"Image {image_path.name}")


def build_image_video(image_files, total_duration):
    print("\n=== Building image slideshow ===")
    print(f"Image display time: {SECONDS_PER_IMAGE} seconds per image")

    if not image_files:
        raise RuntimeError("No images found.")

    segment_dir = TEMP_DIR / "image_segments"
    segment_dir.mkdir(parents=True, exist_ok=True)

    required_segments = math.ceil(total_duration / SECONDS_PER_IMAGE)
    playlist_images = [image_files[i % len(image_files)] for i in range(required_segments)]

    segment_files = []

    for idx, image in enumerate(playlist_images, start=1):
        remaining = total_duration - ((idx - 1) * SECONDS_PER_IMAGE)
        duration = min(SECONDS_PER_IMAGE, remaining)

        if duration <= 0:
            break

        segment_path = segment_dir / f"segment_{idx:04d}.mp4"

        print(f"\nSegment {idx}/{required_segments}: {image.name} for {duration:.1f}s")

        make_image_segment(image, segment_path, duration)
        segment_files.append(segment_path)

    concat_file = TEMP_DIR / "video_segments.txt"

    with concat_file.open("w", encoding="utf-8") as f:
        for seg in segment_files:
            f.write(f"file '{escape_concat_path(seg)}'\n")

    slideshow = TEMP_DIR / "slideshow_raw.mp4"

    run_ffmpeg_progress([
        "ffmpeg", "-y",
        "-f", "concat",
        "-safe", "0",
        "-i", str(concat_file),
        "-c", "copy",
        str(slideshow)
    ], total_duration, "Joining slideshow")

    return slideshow

def build_overlay_video(base_video, overlay_files, total_duration):
    print("\n=== Applying overlays ===")

    if not OVERLAY_ENABLED or not overlay_files:
        print("No overlays found or overlay disabled. Skipping.")
        return base_video

    # Use first overlay for now. Later you can extend this to rotate multiple overlays.
    overlay = overlay_files[0]
    output = TEMP_DIR / "video_with_overlay.mp4"

    max_overlay_width = int(WIDTH * OVERLAY_MAX_WIDTH_RATIO)
    x_expr, y_expr = position_expr(OVERLAY_POSITION, OVERLAY_MARGIN)

    if HEARTBEAT_ENABLED:
        # Heartbeat using scale2ref with sinusoidal pulse.
        # Note: simple but visually effective.
        filter_complex = (
            f"[1:v]format=rgba,"
            f"scale=w='min({max_overlay_width},iw)*(1+{HEARTBEAT_STRENGTH}*abs(sin(2*PI*{HEARTBEAT_SPEED}*t)))':h=-1:eval=frame[ov];"
            f"[0:v][ov]overlay=x={x_expr}:y={y_expr}:format=auto[outv]"
            )
    else:
        filter_complex = (
            f"[1:v]format=rgba,"
            f"scale=w='min({max_overlay_width},iw)*(1+{HEARTBEAT_STRENGTH}*abs(sin(2*PI*{HEARTBEAT_SPEED}*t)))':h=-1:eval=frame[ov];"
            f"[0:v][ov]overlay=x={x_expr}:y={y_expr}:format=auto[outv]"
            )

    run([
        "ffmpeg", "-y",
        "-i", str(base_video),
        "-loop", "1",
        "-t", str(total_duration),
        "-i", str(overlay),
        "-filter_complex", filter_complex,
        "-map", "[outv]",
        "-r", str(FPS),
        "-c:v", "libx264",
        "-preset", PRESET,
        "-b:v", VIDEO_BITRATE,
        "-pix_fmt", "yuv420p",
        str(output)
    ])



    return output


def combine_video_audio(video_file, audio_file, total_duration):
    print("\n=== Combining final video + audio ===")

    run([
        "ffmpeg", "-y",
        "-i", str(video_file),
        "-i", str(audio_file),
        "-t", str(total_duration),
        "-map", "0:v:0",
        "-map", "1:a:0",
        "-c:v", "copy",
        "-c:a", "aac",
        "-b:a", AUDIO_BITRATE,
        "-shortest",
        str(OUTPUT_FILE)
    ])

    print("\n========================================")
    print("DONE")
    print(f"Output: {OUTPUT_FILE}")
    print("========================================")


def main():
    require_ffmpeg()
    ensure_dirs()

    if TEMP_DIR.exists():
        shutil.rmtree(TEMP_DIR)
    TEMP_DIR.mkdir(parents=True, exist_ok=True)

    image_files = list_files(IMAGES_DIR, IMAGE_EXTS)
    audio_files = list_files(AUDIO_DIR, AUDIO_EXTS)
    overlay_files = list_files(OVERLAYS_DIR, OVERLAY_EXTS)

    print("Images found:", len(image_files))
    print("Audio files found:", len(audio_files))
    print("Overlays found:", len(overlay_files))

    if not audio_files:
        raise RuntimeError(f"No audio files found in: {AUDIO_DIR}")

    if not image_files:
        raise RuntimeError(f"No image files found in: {IMAGES_DIR}")

    final_audio, total_duration = build_audio(audio_files)
    slideshow = build_image_video(image_files, total_duration)
    video_with_overlay = build_overlay_video(slideshow, overlay_files, total_duration)
    combine_video_audio(video_with_overlay, final_audio, total_duration)


if __name__ == "__main__":
    main()
