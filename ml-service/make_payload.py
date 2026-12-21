"""Create ml-service/test_payload.json from the first row of the dataset sample."""
from pathlib import Path
import json

import joblib
import pandas as pd

ROOT = Path(__file__).resolve().parent.parent
bundle = joblib.load(ROOT / "ml-service/models/model_bundle.joblib")
features = bundle["features"]
source = ROOT / "dataset/sample_orders.csv"
if not source.exists():
    source = ROOT / "dataset/demo_orders.csv"
row = pd.read_csv(source, nrows=1).loc[0, features]
payload = {}
for key, value in row.items():
    payload[key] = (None if pd.isna(value) else value.item() if hasattr(value, "item") else value)
out = ROOT / "ml-service/test_payload.json"
out.write_text(json.dumps(payload, indent=2), encoding="utf-8")
print(f"Created {out} with {len(payload)} features from {source.name}")
