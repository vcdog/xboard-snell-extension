# Build a derived test-only image; preserve the upstream entrypoint and services.
ARG XBOARD_BASE=ghcr.io/cedar2025/xboard:e68fec5
FROM ${XBOARD_BASE}
USER root
ARG XSE_REVISION=unknown
LABEL org.opencontainers.image.title="Xboard-test Snell UAT" io.ijeko.xse.revision="${XSE_REVISION}"
COPY panel/ /opt/xse-panel/
RUN set -eu; \
    test "$(git -C /www rev-parse HEAD)" = e68fec50ef48d86f7666c5ff5e758f2a6e9fa313; \
    python3 /opt/xse-panel/apply.py /www --backup /tmp/xse-image-backup --check; \
    python3 /opt/xse-panel/apply.py /www --backup /tmp/xse-image-backup --apply; \
    cp /tmp/xse-image-backup/manifest.json /opt/xse-panel-manifest.json; \
    rm -rf /tmp/xse-image-backup /opt/xse-panel
