"""Build dataset/sample_orders.csv from the Kaggle Olist Brazilian e-commerce data.

Usage:
    python dataset/preprocess.py                 # downloads Olist with kagglehub
    python dataset/preprocess.py <raw_folder>    # uses a folder with the olist_*_dataset.csv files
    python dataset/preprocess.py <raw_folder> 500   # choose the sample size (default 300)

The full raw data (~45 MB zipped, 100k+ rows) is NOT stored in GitHub. Only the small
processed sample written by this script is committed. Target rule (same as the notebook):
happy = 1 when review_score >= 4, otherwise 0.
"""
import json
import sys
from pathlib import Path

import pandas as pd

HERE = Path(__file__).resolve().parent
OPTIONS = json.loads((HERE.parent / "docs" / "feature_options.json").read_text(encoding="utf-8"))
FEATURES = [
    "price", "freight_value", "product_weight_g", "product_length_cm", "product_height_cm",
    "product_width_cm", "payment_installments", "payment_value", "delivery_days",
    "estimated_days", "purchase_month", "order_status", "payment_type",
    "customer_state", "product_category_name",
]
INT_COLS = ["product_weight_g", "product_length_cm", "product_height_cm", "product_width_cm",
            "payment_installments", "delivery_days", "estimated_days", "purchase_month"]


def locate_raw(argument):
    if argument:
        return Path(argument)
    import kagglehub  # imported lazily so the script works offline with a local folder
    return Path(kagglehub.dataset_download("olistbr/brazilian-ecommerce"))


def read(raw, name, columns):
    return pd.read_csv(raw / f"olist_{name}_dataset.csv", usecols=columns)


def build(raw, n_rows=300):
    orders = read(raw, "orders", ["order_id", "customer_id", "order_status",
                                  "order_purchase_timestamp", "order_delivered_customer_date",
                                  "order_estimated_delivery_date"])
    items = read(raw, "order_items", ["order_id", "product_id", "price", "freight_value"])
    cust = read(raw, "customers", ["customer_id", "customer_state"])
    prod = read(raw, "products", ["product_id", "product_category_name", "product_weight_g",
                                  "product_length_cm", "product_height_cm", "product_width_cm"])
    pay = read(raw, "order_payments", ["order_id", "payment_type", "payment_installments",
                                       "payment_value"]).drop_duplicates("order_id")
    rev = read(raw, "order_reviews", ["order_id", "review_score"]).drop_duplicates("order_id")

    df = (items.merge(orders, on="order_id").merge(cust, on="customer_id")
          .merge(prod, on="product_id").merge(pay, on="order_id").merge(rev, on="order_id"))
    for col in ("order_purchase_timestamp", "order_delivered_customer_date",
                "order_estimated_delivery_date"):
        df[col] = pd.to_datetime(df[col], errors="coerce")
    df["delivery_days"] = (df["order_delivered_customer_date"] - df["order_purchase_timestamp"]).dt.days
    df["estimated_days"] = (df["order_estimated_delivery_date"] - df["order_purchase_timestamp"]).dt.days
    df["purchase_month"] = df["order_purchase_timestamp"].dt.month
    df["happy"] = (df["review_score"] >= 4).astype(int)

    df = df.dropna(subset=FEATURES)
    for col in ("order_status", "payment_type", "customer_state", "product_category_name"):
        df = df[df[col].isin(OPTIONS[col])]
    df = df[(df["payment_installments"] >= 1) & (df["delivery_days"] >= 0) & (df["estimated_days"] >= 0)]
    sample = df.drop_duplicates("order_id").sample(n=min(n_rows, len(df)), random_state=42)
    sample = sample[["order_id"] + FEATURES + ["happy"]].reset_index(drop=True)
    sample[INT_COLS] = sample[INT_COLS].astype(int)
    return sample


if __name__ == "__main__":
    raw_folder = locate_raw(sys.argv[1] if len(sys.argv) > 1 else None)
    size = int(sys.argv[2]) if len(sys.argv) > 2 else 300
    out = build(raw_folder, size)
    out.to_csv(HERE / "sample_orders.csv", index=False)
    print(f"Wrote {len(out)} rows to {HERE / 'sample_orders.csv'}; happy share = {out['happy'].mean():.3f}")
