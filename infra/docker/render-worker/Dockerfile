# Isolated PDF render worker (D-036): Chromium via Gotenberg, reachable only on the internal
# network, no public port. Noto Sans and Noto Sans Devanagari are baked in so ₹ and Hindi
# render the same on every machine.
FROM gotenberg/gotenberg:8
USER root
RUN apt-get update \
 && apt-get install -y --no-install-recommends fonts-noto-core \
 && fc-cache -f \
 && rm -rf /var/lib/apt/lists/*
USER gotenberg
# 30 s per render; Chromium restarts after 100 conversions to bound memory.
CMD ["gotenberg", "--api-timeout=30s", "--chromium-restart-after=100", "--chromium-auto-start=true", "--log-format=json"]
