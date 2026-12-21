# ---- stage 1: build the production Angular bundle ----
FROM node:22-alpine AS build
WORKDIR /app
COPY package*.json ./
RUN npm ci
COPY . .
RUN npm run build -- --configuration production

# ---- stage 2: serve it with nginx and proxy /api to the PHP container ----
FROM nginx:1.27-alpine
LABEL org.opencontainers.image.title="frontend" \
      org.opencontainers.image.description="Angular UI served by nginx"
COPY nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=build /app/dist/frontend/browser /usr/share/nginx/html
EXPOSE 80
HEALTHCHECK --interval=10s --timeout=5s --start-period=5s --retries=6 \
    CMD wget -qO- http://127.0.0.1/ >/dev/null || exit 1
