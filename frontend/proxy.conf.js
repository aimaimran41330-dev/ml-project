// Dev-server proxy for the Angular frontend.
// Local run (npm start)      -> http://localhost:5000
// Docker Compose run         -> http://backend:5000  (set via API_PROXY_TARGET)
module.exports = [
  {
    context: ["/api"],
    target: process.env["API_PROXY_TARGET"] || "http://localhost:5000",
    secure: false,
    changeOrigin: true,
    pathRewrite: { "^/api": "" }
  }
];
