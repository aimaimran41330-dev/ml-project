# Lab 13 — Deploy the ML project with Docker, Compose & GitHub Actions CI

This applies the Lab 13 pipeline (the "deploy your semester project" exercise) to the
**Customer Satisfaction Prediction** project (Random Forest + SHAP novelty).

## What was added
- `backend/Dockerfile`, `backend/.dockerignore` — package the Flask API.
- `frontend/Dockerfile`, `frontend/.dockerignore` — package the Angular app.
- `frontend/proxy.conf.js` — sends `/api` calls to Flask (localhost locally, `backend` in Docker).
- `compose.yaml` — runs backend + frontend together.
- `.github/workflows/docker-build.yml` — CI builds both images on every push.
- `backend/app.py` now runs on `0.0.0.0:5000` (needed inside Docker).
- `frontend/angular.json` now points `ng serve` at `proxy.conf.js`.

## Run it locally with Docker Compose
1. Start **Docker Desktop** (wait for "Engine running").
2. In the project root:
   ```powershell
   docker compose up --build
   ```
3. Open **http://localhost:4200** → fill the form → **Run prediction**.
   You get Happy / Unhappy **plus** the SHAP "Why this result?" bars — served from Docker.
4. Stop with `Ctrl+C`, then `docker compose down`.

## Run it locally WITHOUT Docker (normal dev)
- Terminal 1 (backend): `cd backend` → `python app.py`  (runs on port 5000)
- Terminal 2 (frontend): `cd frontend` → `npm start`     (opens http://localhost:4200)

## Push to GitHub (triggers CI)
```powershell
git add .
git commit -m "Lab 13: add Docker, Compose and GitHub Actions CI"
git push
```
Then GitHub → **Actions** → "Full Stack Docker Build" should go **green**.

## Architecture
- Browser loads Angular on **4200**, calls Flask on **5000** via the `/api` proxy.
- Docker Compose builds one image per service and runs them on a shared network
  (the frontend reaches the backend by the service name `backend`).
- GitHub Actions CI runs `docker compose build` on a clean Linux runner — this proves
  the images build; it is not, by itself, proof of model accuracy or deployment.

## Research-paper note
Add a short **reproducibility / deployment** subsection: software architecture,
technologies (Angular, Flask, Docker, Compose, GitHub Actions), the container config,
the repository URL, the CI workflow, and a screenshot of the green CI run as verification.
