import os
from pathlib import Path
import joblib
import numpy as np
import pandas as pd
from flask import Flask, jsonify, request

BASE = Path(__file__).resolve().parent
BUNDLE_PATH = Path(os.environ.get("MODEL_BUNDLE_PATH", BASE / "models/model_bundle.joblib"))
BUNDLE = joblib.load(BUNDLE_PATH)
MODEL = BUNDLE["pipeline"]
FEATURES = BUNDLE["features"]
TASK = BUNDLE.get("task", "classification")

# ---- NOVELTY: SHAP explainability (set up once at startup, degrades gracefully) ----
EXPLAINER = None
COL_TO_ORIG = None
try:
    import shap
    PRE = MODEL.named_steps["preprocess"]
    RF = MODEL.named_steps["model"]
    EXPLAINER = shap.TreeExplainer(RF)          # tree_path_dependent -> no background data needed

    def _original_of(encoded_name):
        body = encoded_name.split("__", 1)[1]    # strip 'cat__' / 'remainder__'
        for f in FEATURES:
            if body == f or body.startswith(f + "_"):
                return f
        return body

    COL_TO_ORIG = [_original_of(n) for n in PRE.get_feature_names_out()]
    print("SHAP explainer ready.")
except Exception as exc:                          # shap missing or any setup issue
    print("SHAP disabled:", exc)

# human-readable labels for the explanation box
LABELS = {
    "price": "Price", "freight_value": "Freight / shipping",
    "product_weight_g": "Product weight", "product_length_cm": "Product length",
    "product_height_cm": "Product height", "product_width_cm": "Product width",
    "payment_installments": "Payment installments", "payment_value": "Payment value",
    "delivery_days": "Delivery days", "estimated_days": "Estimated days",
    "purchase_month": "Purchase month", "order_status": "Order status",
    "payment_type": "Payment type", "customer_state": "Customer state",
    "product_category_name": "Product category",
}

def explain(frame):
    """Return top per-feature contributions toward 'happy' for one input row."""
    if EXPLAINER is None:
        return None
    Xt = MODEL.named_steps["preprocess"].transform(frame)
    Xt = Xt.toarray() if hasattr(Xt, "toarray") else np.asarray(Xt)
    sv = EXPLAINER.shap_values(Xt)
    arr = np.asarray(sv)
    if arr.ndim == 3:            # (samples, features, classes)  new shap
        vals = arr[0, :, 1]
    elif isinstance(sv, list):   # [class0, class1]              older shap
        vals = np.asarray(sv[1])[0]
    else:                        # (samples, features)
        vals = arr[0]
    agg = {}
    for orig, v in zip(COL_TO_ORIG, vals):
        agg[orig] = agg.get(orig, 0.0) + float(v)
    ordered = sorted(agg.items(), key=lambda kv: abs(kv[1]), reverse=True)[:6]
    return [{"feature": f, "label": LABELS.get(f, f),
             "contribution": round(v, 4),
             "direction": "happy" if v >= 0 else "unhappy"} for f, v in ordered]

app = Flask(__name__)

@app.get("/health")
def health():
    return jsonify(status="ok", features=len(FEATURES), task=TASK,
                   explainability=EXPLAINER is not None)

@app.post("/predict")
def predict():
    data = request.get_json(silent=True)
    if not isinstance(data, dict):
        return jsonify(error="Expected a JSON object"), 400
    missing = [f for f in FEATURES if f not in data]
    extra = [f for f in data if f not in FEATURES]
    if missing or extra:
        return jsonify(error="Input schema mismatch", missing=missing, extra=extra), 400
    frame = pd.DataFrame([[data[f] for f in FEATURES]], columns=FEATURES)
    try:
        prediction = MODEL.predict(frame)[0]
        prediction = prediction.item() if hasattr(prediction, "item") else prediction
        result = {"prediction": prediction, "task": TASK,
                  "disclaimer": "Research/teaching prototype only."}
        if TASK == "classification" and hasattr(MODEL, "predict_proba"):
            result["probabilities"] = MODEL.predict_proba(frame)[0].tolist()
        explanations = explain(frame)          # NOVELTY
        if explanations is not None:
            result["explanations"] = explanations
        return jsonify(result)
    except (ValueError, TypeError) as exc:
        return jsonify(error="Invalid input", detail=str(exc)), 400
    except Exception:
        app.logger.exception("Prediction failed")
        return jsonify(error="Prediction processing failed"), 500

if __name__ == "__main__":
    app.run(host="0.0.0.0", port=5000, debug=False)
