#!/usr/bin/env bash
# Adds the :latest tag next to the semantic version tag of every built image.
# Usage: docker compose build && bash scripts/tag-images.sh [version]
set -euo pipefail
VERSION="${1:-${APP_VERSION:-1.0.0}}"
PREFIX="${IMAGE_PREFIX:-ml-research}"
for service in ml-service php-api frontend; do
  docker tag "${PREFIX}/${service}:${VERSION}" "${PREFIX}/${service}:latest"
done
docker images --filter "reference=${PREFIX}/*"
