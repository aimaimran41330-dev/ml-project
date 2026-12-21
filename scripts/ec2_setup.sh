#!/usr/bin/env bash
# Run ONCE on a fresh Ubuntu EC2 instance:  bash ec2_setup.sh
# Installs Docker Engine + Compose plugin, clones the repository and starts the stack on port 80.
set -euo pipefail
REPO_URL="${REPO_URL:-https://github.com/aimaimran41330-dev/ml-project.git}"

sudo apt-get update -y
sudo apt-get install -y git curl ca-certificates
curl -fsSL https://get.docker.com | sudo sh
sudo usermod -aG docker "$USER"

cd "$HOME"
[ -d ml-project ] || git clone "$REPO_URL" ml-project
cd ml-project
PUBLIC_IP="$(curl -s http://checkip.amazonaws.com || true)"
cp -n .env.example .env
sed -i "s|^WEB_PORT=.*|WEB_PORT=80|" .env
sed -i "s|^CORS_ORIGINS=.*|CORS_ORIGINS=http://${PUBLIC_IP}|" .env
sudo docker compose up -d --build
sudo docker compose ps
echo "Open http://${PUBLIC_IP}/ in your browser."
