// Dev-server proxy (npm start): /api/* is forwarded to the PHP API and "/api" is stripped.
// Default: the PHP container published on 127.0.0.1:8000 by `docker compose up`.
module.exports = [
  {
    context: ["/api"],
    target: process.env["API_PROXY_TARGET"] || "http://localhost:8000",
    secure: false,
    changeOrigin: true,
    pathRewrite: { "^/api": "" }
  }
];
