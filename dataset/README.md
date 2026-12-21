# Dataset

**Source:** Brazilian E-Commerce Public Dataset by Olist (Kaggle: `olistbr/brazilian-ecommerce`). Raw files are not stored in Git.

| File | Content |
|---|---|
| `preprocess.py` | Builds `sample_orders.csv` from the raw Olist tables (`python dataset/preprocess.py [raw_folder] [rows]`; without a folder it downloads the data with `kagglehub`) |
| `sample_orders.csv` | Processed sample used by the API catalog (**generate it with the script, then commit it**) |
| `demo_orders.csv` | 30 **synthetic** rows used only until `sample_orders.csv` exists. Not real data |

## Data dictionary (15 model inputs)
| Column | Type | Meaning |
|---|---|---|
| price | float | Item price in BRL |
| freight_value | float | Shipping cost in BRL |
| product_weight_g, product_length_cm, product_height_cm, product_width_cm | int | Product size |
| payment_installments | int (1-24) | Number of instalments |
| payment_value | float | Total payment in BRL |
| delivery_days | int | Days from purchase to delivery |
| estimated_days | int | Days from purchase to the promised delivery date |
| purchase_month | int (1-12) | Month of purchase |
| order_status | category | approved, canceled, delivered, invoiced, processing, shipped, unavailable |
| payment_type | category | boleto, credit_card, debit_card, unknown, voucher |
| customer_state | category | Brazilian state code (SP, RJ, ...) |
| product_category_name | category | Product category (Portuguese names) |
| happy (sample only) | 0/1 | Target: 1 when review_score >= 4 |

Allowed category values: [`docs/feature_options.json`](../docs/feature_options.json).
