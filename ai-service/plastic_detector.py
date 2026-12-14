"""Run the trained transparent/colored bottle detector and emit JSON."""

from __future__ import annotations

import argparse
import contextlib
import io
import json
import os
from pathlib import Path

import cv2


ROOT = Path(__file__).resolve().parents[1]
DEFAULT_MODEL = ROOT / "ai-service" / "models" / "plastic_bottles" / "best.pt"
os.environ.setdefault("YOLO_CONFIG_DIR", str(ROOT / ".ultralytics"))

from ultralytics import YOLO


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("image", type=Path)
    parser.add_argument("--output", required=True, type=Path)
    parser.add_argument("--model", type=Path, default=DEFAULT_MODEL)
    parser.add_argument("--conf", type=float, default=0.25)
    args = parser.parse_args()

    if not args.image.is_file():
        raise SystemExit("Input image does not exist.")
    if not args.model.is_file():
        raise SystemExit(f"Detector weights not found: {args.model}")

    # Keep stdout machine-readable for the PHP caller; Ultralytics logs are hidden.
    with contextlib.redirect_stdout(io.StringIO()):
        model = YOLO(str(args.model))
        result = model.predict(source=str(args.image), conf=args.conf, imgsz=640, verbose=False)[0]

    detections: list[dict[str, object]] = []
    counts = {"transparent_bottle": 0, "colored_bottle": 0}
    if result.boxes is not None:
        for box in result.boxes:
            class_id = int(box.cls.item())
            class_name = str(model.names[class_id])
            if class_name not in counts:
                continue
            counts[class_name] += 1
            detections.append({
                "class_id": class_id,
                "class_name": class_name,
                "confidence": round(float(box.conf.item()), 4),
                "xyxy": [round(float(value), 2) for value in box.xyxy[0].tolist()],
            })

    args.output.parent.mkdir(parents=True, exist_ok=True)
    plotted = result.plot()
    if not cv2.imwrite(str(args.output), plotted):
        raise SystemExit("Could not save the detector preview image.")

    print(json.dumps({"counts": counts, "detections": detections}, separators=(",", ":")))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
