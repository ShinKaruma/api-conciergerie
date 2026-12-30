FROM ubuntu:26.04

RUN apt-get update \
    && DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends \
        python3 apksigner aapt \
    && command -v apksigner \
    && command -v aapt2 \
    && rm -rf /var/lib/apt/lists/*

ENTRYPOINT ["python3", "/publisher.py"]
