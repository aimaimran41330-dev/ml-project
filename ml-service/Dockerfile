FROM python:3.13-slim
LABEL org.opencontainers.image.title="ml-service" \
      org.opencontainers.image.description="Flask inference service: Random Forest + SHAP"
ENV PYTHONUNBUFFERED=1 \
    PIP_NO_CACHE_DIR=1 \
    MODEL_BUNDLE_PATH=/app/models/model_bundle.joblib
WORKDIR /app
COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt
COPY app.py .
COPY models ./models
EXPOSE 5000
HEALTHCHECK --interval=10s --timeout=5s --start-period=60s --retries=6 \
    CMD python -c "import urllib.request,sys; sys.exit(0 if urllib.request.urlopen('http://127.0.0.1:5000/health').status == 200 else 1)"
CMD ["python", "app.py"]
