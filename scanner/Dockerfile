# syntax=docker/dockerfile:1
# Service de lecture des scans (Python + OpenCV), appelé par le worker Symfony.
#
# Image Debian (glibc) et non Alpine : OpenCV et PyMuPDF ne publient pas de paquets
# précompilés pour musl, l'image PHP (FrankenPHP Alpine) ne peut donc pas les accueillir.
FROM python:3.13-slim

ENV PYTHONDONTWRITEBYTECODE=1 PYTHONUNBUFFERED=1 TICKLY_ROOT=/app/var

WORKDIR /scanner
COPY requirements.txt ./
RUN pip install --no-cache-dir -r requirements.txt
COPY tickly_scanner ./tickly_scanner

EXPOSE 8000
HEALTHCHECK --interval=10s --timeout=3s --start-period=10s \
    CMD python -c "import urllib.request; urllib.request.urlopen('http://127.0.0.1:8000/health')"
CMD ["python", "-m", "tickly_scanner.server"]
