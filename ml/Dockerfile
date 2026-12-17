# ML service for Cipher News: embeddings and topic classification over HTTP.
FROM python:3.12-slim

ENV PYTHONDONTWRITEBYTECODE=1 PYTHONUNBUFFERED=1 \
    FASTEMBED_CACHE=/opt/models HF_HUB_DISABLE_TELEMETRY=1

WORKDIR /srv
COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt

# Download the embedding model at build time, so the container starts fast
# and never needs the internet at runtime.
RUN python -c "from fastembed import TextEmbedding; TextEmbedding('BAAI/bge-small-en-v1.5', cache_dir='/opt/models')"

COPY newsml ./newsml
COPY models ./models

RUN useradd --system --uid 10001 ml && chown -R ml /opt/models
USER ml
EXPOSE 8000
HEALTHCHECK --interval=30s --timeout=10s --start-period=60s --retries=3 \
    CMD python -c "import urllib.request; urllib.request.urlopen('http://127.0.0.1:8000/health', timeout=8)"
CMD ["uvicorn", "newsml.api:app", "--host", "0.0.0.0", "--port", "8000", "--workers", "1"]
