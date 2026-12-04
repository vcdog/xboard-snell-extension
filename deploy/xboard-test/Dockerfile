# Build a version-adapted UAT image; never publish or replace a running container.
ARG XBOARD_BASE=ghcr.io/cedar2025/xboard:e68fec5
FROM ${XBOARD_BASE}
USER root
ARG XSE_REVISION=unknown
ARG XBOARD_UPSTREAM_COMMIT=e68fec50ef48d86f7666c5ff5e758f2a6e9fa313
LABEL org.opencontainers.image.title="Xboard-test Snell UAT" io.ijeko.xse.revision="${XSE_REVISION}" io.ijeko.xse.upstream="${XBOARD_UPSTREAM_COMMIT}"
COPY panel/ /opt/xse-panel/
RUN set -eu; \
    python3 /opt/xse-panel/apply.py /www --backup /tmp/xse-image-backup --upstream-commit "$XBOARD_UPSTREAM_COMMIT" --require-admin-assets --check --report /opt/xse-compatibility.json; \
    python3 /opt/xse-panel/apply.py /www --backup /tmp/xse-image-backup --upstream-commit "$XBOARD_UPSTREAM_COMMIT" --require-admin-assets --apply; \
    cp /tmp/xse-image-backup/manifest.json /opt/xse-panel-manifest.json; \
    rm -rf /tmp/xse-image-backup /opt/xse-panel
