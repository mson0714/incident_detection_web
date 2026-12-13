# AI workers

Every model the web uses runs as a small local worker started from this repo (see `docs/DEMO.md` for setup):

| Folder | Model | Start | Port |
|---|---|---|---|
| `ml/accident/` | X3D-S tile scan (`ml/models/accident/x3d_tiles_best.pt`) | `scripts/run-accident-worker.ps1` | 8093 |
| `ml/flood/` | CLIP zero-shot + 3-of-4 rule (`ml/flood/config.yaml`) | `scripts/run-flood-worker.ps1` | 8094 |
| `ml/redlight/` | YOLO vehicles + light model | `scripts/run-redlight-worker.ps1` | 8091 |
| `ml/helmet_detection/` | YOLO helmet / no-helmet heads | `scripts/run-helmet-worker.ps1` | 8092 |

`ml/accident/` and `ml/flood/` are copied from the AI repo (`incident_detection`, where the models are trained and
evaluated); keep the two in step when the rule or thresholds change. `ml/common/event_schema.py` is the shared
`PipelineEvent`. Tests: `py -3.12 -m pytest ml/tests`.

## Flood Detection baseline (older, not used by the web)

The baseline is intentionally lightweight: deterministic RGB/HSV statistics and texture features feed a `HistGradientBoostingClassifier`. It is suitable for CPU inference and is a reference point for Stage 2 experiments; it does not estimate water depth.

## Stage 2 data preparation

Put images under class folders, for example:

```text
raw/flooded/*.jpg
raw/normal/*.jpg
```

Then run from `web/`:

```powershell
python -m ml.flood_detection.dataset --input data/flood/raw --output data/flood/processed
python -m ml.flood_detection.baseline --dataset data/flood/processed --model ml/models/flood-baseline.joblib
uvicorn ml.flood_detection.service:app --port 8090
```

For frame sequences, pass a labels CSV containing `image,label,group`; `group` should identify a video or camera session so frames from one source never cross train/validation/test splits. `dataset_report.json` records invalid files, class balance, image size, seed and split counts.
