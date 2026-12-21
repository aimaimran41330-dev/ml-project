#!/usr/bin/env bash
# End-to-end quality gate: drives the running stack (nginx -> PHP API -> Flask ML model) with curl.
# Usage: API_BASE=http://localhost:8080/api WEB_URL=http://localhost:8080 bash tests/e2e/run_e2e.sh
set -u
API_BASE="${API_BASE:-http://localhost:8080/api}"
WEB_URL="${WEB_URL:-http://localhost:8080}"
ORIGIN="${ORIGIN:-http://localhost:8080}"
SKIP_WEB="${SKIP_WEB:-0}"
USER_NAME="e2e_$(date +%s)_$RANDOM"
PASS_WORD="e2e-password-123"
failures=0
total=0

check() { # check "name" expected actual
  total=$((total + 1))
  if [ "$2" = "$3" ]; then echo "PASS  $1"; else echo "FAIL  $1 (expected '$2', got '$3')"; failures=$((failures + 1)); fi
}
check_true() { # check_true "name" condition-result(0=true)
  total=$((total + 1))
  if [ "$2" = "0" ]; then echo "PASS  $1"; else echo "FAIL  $1"; failures=$((failures + 1)); fi
}
status() { curl -s -o /dev/null -w '%{http_code}' "$@"; }

echo "== waiting for the stack =="
for i in $(seq 1 60); do
  state=$(curl -s "$API_BASE/health" | jq -r '.ml_service.status // empty' 2>/dev/null)
  [ "$state" = "ok" ] && break
  sleep 3
done
health=$(curl -s "$API_BASE/health")
echo "$health"

echo "== frontend & health =="
if [ "$SKIP_WEB" != "1" ]; then
  web=$(curl -s "$WEB_URL/")
  echo "$web" | grep -q "<app-root"; check_true "frontend serves the Angular app" $?
fi
check "PHP API health" "ok" "$(echo "$health" | jq -r '.status')"
check "ML service reachable through PHP" "ok" "$(echo "$health" | jq -r '.ml_service.status')"

echo "== user registration and login =="
check "register returns 201" "201" "$(status -X POST "$API_BASE/auth/register" -H 'Content-Type: application/json' -d "{\"username\":\"$USER_NAME\",\"password\":\"$PASS_WORD\"}")"
check "duplicate username returns 409" "409" "$(status -X POST "$API_BASE/auth/register" -H 'Content-Type: application/json' -d "{\"username\":\"$USER_NAME\",\"password\":\"$PASS_WORD\"}")"
check "weak password returns 422" "422" "$(status -X POST "$API_BASE/auth/register" -H 'Content-Type: application/json' -d '{"username":"someone","password":"1"}')"
check "wrong password returns 401" "401" "$(status -X POST "$API_BASE/auth/login" -H 'Content-Type: application/json' -d "{\"username\":\"$USER_NAME\",\"password\":\"wrong-password\"}")"
login=$(curl -s -X POST "$API_BASE/auth/login" -H 'Content-Type: application/json' -d "{\"username\":\"$USER_NAME\",\"password\":\"$PASS_WORD\"}")
TOKEN=$(echo "$login" | jq -r '.token')
check "login returns a 64-char token" "64" "${#TOKEN}"
AUTH="Authorization: Bearer $TOKEN"
check "/auth/me returns the username" "$USER_NAME" "$(curl -s -H "$AUTH" "$API_BASE/auth/me" | jq -r '.username')"

echo "== catalog =="
check "catalog without token returns 401" "401" "$(status "$API_BASE/orders")"
orders=$(curl -s -H "$AUTH" "$API_BASE/orders?per_page=5")
total_orders=$(echo "$orders" | jq -r '.total')
[ "$total_orders" -gt 0 ] 2>/dev/null; check_true "catalog lists records (total=$total_orders)" $?
ORDER_ID=$(echo "$orders" | jq -r '.items[0].order_id')
check "order details return 200" "200" "$(status -H "$AUTH" "$API_BASE/orders/$ORDER_ID")"
check "unknown order returns 404" "404" "$(status -H "$AUTH" "$API_BASE/orders/NOT-A-REAL-ID")"

echo "== research model flow =="
FEATURES=$(curl -s -H "$AUTH" "$API_BASE/orders/$ORDER_ID" | jq -c '{price,freight_value,product_weight_g,product_length_cm,product_height_cm,product_width_cm,payment_installments,payment_value,delivery_days,estimated_days,purchase_month,order_status,payment_type,customer_state,product_category_name}')
BODY=$(echo "$FEATURES" | jq -c --arg id "$ORDER_ID" '. + {order_id: $id}')
check "prediction without token returns 401" "401" "$(status -X POST "$API_BASE/predict" -H 'Content-Type: application/json' -d "$BODY")"
prediction=$(curl -s -X POST "$API_BASE/predict" -H "$AUTH" -H 'Content-Type: application/json' -d "$BODY")
echo "$prediction" | jq -c '{id, label, happy_probability, served_by}'
label=$(echo "$prediction" | jq -r '.label')
case "$label" in happy|unhappy) check_true "prediction label is happy/unhappy ($label)" 0 ;; *) check_true "prediction label is happy/unhappy ($label)" 1 ;; esac
sum=$(echo "$prediction" | jq -r '(.probabilities[0] + .probabilities[1]) * 1000 | round')
check "probabilities add up to 1" "1000" "$sum"
explained=$(echo "$prediction" | jq -r '.explanations | length')
[ "$explained" -gt 0 ] 2>/dev/null; check_true "SHAP explanations returned ($explained factors)" $?
check "result is served by the PHP API" "php-api" "$(echo "$prediction" | jq -r '.served_by')"
PRED_ID=$(echo "$prediction" | jq -r '.id')

bad=$(echo "$FEATURES" | jq -c '.purchase_month = 99')
check "invalid input is rejected with 422" "422" "$(status -X POST "$API_BASE/predict" -H "$AUTH" -H 'Content-Type: application/json' -d "$bad")"
check "unknown field is rejected with 422" "422" "$(status -X POST "$API_BASE/predict" -H "$AUTH" -H 'Content-Type: application/json' -d "$(echo "$FEATURES" | jq -c '. + {hacker: 1}')")"

echo "== result submission / history =="
hist=$(curl -s -H "$AUTH" "$API_BASE/predictions")
check "saved prediction appears in history" "true" "$(echo "$hist" | jq -r --argjson id "$PRED_ID" '[.items[].id] | contains([$id])')"
detail=$(curl -s -H "$AUTH" "$API_BASE/predictions/$PRED_ID")
check "history detail keeps the order id" "$ORDER_ID" "$(echo "$detail" | jq -r '.order_id')"

echo "== CORS =="
pre=$(curl -s -D - -o /dev/null -X OPTIONS "$API_BASE/predict" -H "Origin: $ORIGIN" -H 'Access-Control-Request-Method: POST' -H 'Access-Control-Request-Headers: authorization,content-type')
echo "$pre" | head -1 | grep -q " 204"; check_true "preflight returns 204" $?
echo "$pre" | grep -qi "^access-control-allow-origin: $ORIGIN"; check_true "allowed origin is echoed" $?
evil=$(curl -s -D - -o /dev/null "$API_BASE/health" -H 'Origin: http://evil.example')
echo "$evil" | grep -qi "^access-control-allow-origin"; r=$?; [ "$r" -ne 0 ]; check_true "unknown origin gets no CORS header" $?

echo "== logout =="
check "logout returns 204" "204" "$(status -X POST -H "$AUTH" "$API_BASE/auth/logout")"
check "token is rejected after logout" "401" "$(status -H "$AUTH" "$API_BASE/auth/me")"

echo
echo "E2E result: $((total - failures))/$total checks passed"
[ "$failures" -eq 0 ]
