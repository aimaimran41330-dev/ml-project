# Customer Satisfaction Prediction (Olist): PHP + Angular + Docker + CI/CD + AWS + Ansible

Home-based capstone for **DevOps, BSSE Semester VII (Fall 2026)** by **Aima Imran (Roll No. 232046)**.
It turns the semester research model into a multi-service, containerised, tested and cloud-hosted platform.

| Link | URL |
|---|---|
| Repository | https://github.com/aimaimran41330-dev/ml-project |
| Static demo (GitHub Pages, no predictions) | https://aimaimran41330-dev.github.io/ml-project/ |
| Live application (AWS EC2) | `http://<EC2_PUBLIC_IP>/` (add here after deployment) |
| Journal manuscript (PDF) | [`paper/Journal_Manuscript.pdf`](paper/Journal_Manuscript.pdf) (LaTeX sources in [`paper/`](paper/)) |

---

## 1. Research contribution and dataset

* **Problem:** predict whether an e-commerce order will receive a positive review (`happy` = review score of 4 or 5) from 15 order, payment, product and delivery attributes.
* **Baseline paper:** Zaghloul (2024), Random Forest on the Olist data, about 92% accuracy. *(Add the full citation in `paper/refs.bib`.)*
* **Approved novel contribution:** **explainable predictions.** Every prediction returns SHAP values, and the UI shows which inputs pushed the result towards happy or unhappy. Planned next steps are in [`novelty.txt`](novelty.txt).
* **Dataset:** Brazilian E-Commerce Public Dataset by Olist (Kaggle `olistbr/brazilian-ecommerce`).
  * The raw files are not stored in Git. [`dataset/preprocess.py`](dataset/preprocess.py) builds `dataset/sample_orders.csv` from them (see [`dataset/README.md`](dataset/README.md)).
  * Until `sample_orders.csv` is generated, the API catalog uses the clearly labelled **synthetic** file `dataset/demo_orders.csv`.
* **Evaluation (held-out test set of 22,342 orders, positive class = happy):**

| Model | Accuracy | Precision | Recall | F1 | ROC-AUC |
|---|---|---|---|---|---|
| Logistic Regression | 0.747 | 0.838 | 0.825 | 0.831 | 0.711 |
| Decision Tree | 0.744 | 0.843 | 0.813 | 0.828 | 0.720 |
| **Random Forest** | **0.780** | 0.846 | 0.868 | **0.857** | 0.753 |
| XGBoost | 0.770 | 0.858 | 0.833 | 0.845 | **0.762** |

These figures come from the experiment notebook. Confirm the metrics of the deployed 15-input model bundle before submission.

## 2. Multi-technology architecture

![Architecture](docs/architecture.png)

```
Browser -> nginx (Angular build, reverse proxy /api) -> PHP API -> Flask ML service (Random Forest + SHAP)
                                                          |-> SQLite volume (users, tokens, saved predictions)
                                                          '-> dataset/ (read-only catalog of sample orders)
```

| Tier | Folder | Technology | Responsibility |
|---|---|---|---|
| Frontend | `frontend/` | Angular 21, TypeScript, nginx | Login/register, order catalog, prediction form, SHAP chart, saved results |
| PHP backend | `backend-php/` | PHP 8.3, Apache, Composer, PHPUnit, PHPStan | Auth (bearer tokens), validation, catalog, orchestration of the ML service, persistence |
| ML service | `ml-service/` | Python 3.13, Flask, scikit-learn, SHAP | Loads `model_bundle.joblib`, returns prediction, probabilities and explanations |

Communication: the browser only talks to nginx. nginx forwards `/api/*` to the PHP container, and PHP calls `http://ml-service:5000` over the internal Docker bridge network `appnet`. CORS is enforced in PHP by an allow-list (`CORS_ORIGINS`).

### PHP API

| Method and path | Auth | Purpose |
|---|---|---|
| `GET /health` | no | PHP and ML-service status |
| `POST /auth/register` | no | Create an account (username 3-32 chars, password 8-72 chars) |
| `POST /auth/login` | no | Returns a 24-hour bearer token |
| `GET /auth/me`, `POST /auth/logout` | yes | Current user, end the session |
| `GET /orders?page=&per_page=&state=&status=` | yes | Catalog of dataset orders |
| `GET /orders/{id}` | yes | Order details |
| `POST /predict` | yes | Validates the 15 inputs, calls the ML service, stores and returns the result with SHAP factors |
| `GET /predictions`, `GET /predictions/{id}` | yes | Saved results of the current user |

## 3. Local and Docker Compose guide

### Option A: everything in Docker (recommended)
```bash
cp .env.example .env            # Windows PowerShell: Copy-Item .env.example .env
docker compose up -d --build
docker compose ps               # three services should be "healthy"/"Up"
```
Open **http://localhost:8080**, register, log in, pick an order from the catalog and run a prediction.
Stop with `docker compose down` (add `-v` to delete the saved users/predictions volume).

Add the `latest` tag next to `1.0.0`: `bash scripts/tag-images.sh` (images: `ml-research/{ml-service,php-api,frontend}`).

### Option B: run the tiers separately (development)
```bash
# 1) ML service
python -m venv .venv && source .venv/bin/activate      # Windows: .\.venv\Scripts\Activate.ps1
pip install -r ml-service/requirements.txt
python ml-service/app.py                               # http://localhost:5000
# 2) PHP API (needs PHP 8.3 + Composer, or use: docker compose up php-api ml-service)
cd backend-php && composer install
DB_PATH=var/app.sqlite DATASET_DIR=../dataset ML_SERVICE_URL=http://localhost:5000 php -S localhost:8000 -t public public/index.php
# 3) Angular dev server (proxies /api to http://localhost:8000)
cd frontend && npm ci && npm start                     # http://localhost:4200
```

### Tests and checks
| Tier | Command |
|---|---|
| PHP | `cd backend-php && composer install && composer lint && composer stan && composer test` |
| Angular | `cd frontend && npm ci && npm run lint && npm run test:ci && npm run build` |
| ML service | `pip install -r ml-service/requirements.txt && python -m pytest ml-service/tests` |
| Full stack E2E | `docker compose up -d --build && bash tests/e2e/run_e2e.sh` |

No PHP on your computer? Generate `composer.lock` with Docker: `docker run --rm -v "$PWD/backend-php:/app" composer:2 install` (PowerShell: `${PWD}`), then commit the lock file.

### Environment variables (`.env.example`)
`IMAGE_PREFIX`, `APP_VERSION`, `WEB_PORT`, `PHP_PORT`, `ML_PORT`, `CORS_ORIGINS`, `ML_SERVICE_URL`, `MODEL_BUNDLE_PATH`, `DB_PATH`. No secrets are stored in Git; the SQLite database needs no password.

## 4. Decoupled and combined CI/CD

| Pipeline | File | Runs when | Checks |
|---|---|---|---|
| 1. Backend CI | `.github/workflows/backend-ci.yml` | only `backend-php/**` changes | Composer install, `php -l`, PHPStan level 6, 24 PHPUnit tests, build artifact |
| 2. Frontend CI | `.github/workflows/frontend-ci.yml` | only `frontend/**` changes | `npm ci`, ESLint, 12 unit tests, production build, artifact |
| 3. Integration E2E | `.github/workflows/integration-e2e.yml` | every push/PR to `main`/`develop` | Docker Compose up, 26 curl assertions, then the **deploy job (blocked if E2E fails)** |
| Static demo | `.github/workflows/pages.yml` | `frontend/**` changes on `main` | Deploys the Angular build to GitHub Pages |

Failure isolation comes from separate workflows with path filters, so a failing PHP pipeline never changes the status of the frontend pipeline.
Branching: `main` (stable), `develop` (integration), `feature/*` (one per task, merged through pull requests).

**Evidence (add screenshots to `docs/evidence/`):**

| Pipeline | Screenshot |
|---|---|
| backend-ci.yml | `docs/evidence/backend-ci.png` |
| frontend-ci.yml | `docs/evidence/frontend-ci.png` |
| integration-e2e.yml | `docs/evidence/integration-e2e.png` |

## 5. AWS EC2 and Ansible proof of work

### EC2 deployment
1. Launch an **Ubuntu 22.04/24.04** instance (t3.small or larger; the ML image needs about 2 GB RAM) and create/download an SSH key pair.
2. **Security group (least privilege):**

| Type | Port | Source |
|---|---|---|
| SSH | 22 | **My IP** only |
| HTTP | 80 | 0.0.0.0/0 |
| HTTPS (optional) | 443 | 0.0.0.0/0 |

   The PHP (8000) and ML (5000) ports are bound to `127.0.0.1` in `compose.yaml` and need no inbound rule.
3. Connect: `ssh -i key.pem ubuntu@<EC2_PUBLIC_IP>`, then run `bash scripts/ec2_setup.sh` (installs Docker, clones the repo, sets `WEB_PORT=80`, starts the stack). Log out and back in so the `docker` group applies.
4. Open `http://<EC2_PUBLIC_IP>/`.

Optional automatic deployment: add the repository secrets `EC2_HOST`, `EC2_USER`, `EC2_SSH_KEY` and the repository variable `DEPLOY_ENABLED=true`. The deploy job only runs after the E2E job passes.

**Evidence:** `docs/evidence/ec2-instance.png`, `docs/evidence/security-group.png`, `docs/evidence/live-site.png`.

### Ansible (container configuration management)
Run on the machine with Docker access (the EC2 host, with the stack running):
```bash
sudo apt-get install -y ansible python3-docker      # or: pip install ansible docker
ansible-galaxy collection install -r ansible/requirements.yml
cd ansible
ansible-playbook install_monitoring.yml             # first run: changed
ansible-playbook install_monitoring.yml             # second run: changed=0 (idempotent)
```
`ansible/inventory.ini` lists the three containers (`community.docker.docker` connection). The playbook installs and verifies `htop`, `curl` and `net-tools` in every container. It uses the `raw` module because the nginx and PHP images contain no Python, and it works with both `apt` and `apk`.
**Evidence:** save the terminal output of both runs in `docs/evidence/ansible-run1.txt` and `ansible-run2.txt`.

## 6. Research manuscript and citation
* LaTeX sources: [`paper/main.tex`](paper/main.tex), [`paper/refs.bib`](paper/refs.bib), figure in `paper/figures/`.
* Compiled PDF: [`paper/Journal_Manuscript.pdf`](paper/Journal_Manuscript.pdf). The template is IEEE (`IEEEtran`). Upload `paper/` to Overleaf, fill the red `TODO` items, recompile and replace the PDF.
* Target journal and citation: *IEEE-style journal, add the exact venue here.*

## Repository layout
```
backend-php/   PHP API (Composer, PHPUnit, PHPStan, Dockerfile, .dockerignore)
ml-service/    Flask + Random Forest + SHAP (model_bundle.joblib, Dockerfile, tests)
frontend/      Angular UI (Dockerfile + nginx.conf, ESLint, unit tests)
dataset/       Data sample, preprocessing script, data dictionary
ansible/       inventory.ini + install_monitoring.yml
.github/workflows/  backend-ci.yml, frontend-ci.yml, integration-e2e.yml, pages.yml
paper/         LaTeX manuscript + compiled PDF
tests/e2e/     curl end-to-end quality gate
compose.yaml   Multi-container orchestration       .env.example  Variable template
```

## Limitations
GitHub Pages is static, so predictions work only on the Docker/EC2 deployment. The services use the Flask development server and SQLite, which suit a demonstration but not production traffic. A successful image build proves that the images build; it does not prove model accuracy or production readiness.
