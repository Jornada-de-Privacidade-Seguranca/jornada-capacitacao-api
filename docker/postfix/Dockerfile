# Relay SMTP com fila: recebe os e-mails da API na rede do Compose e os repassa
# ao provedor (Brevo), respeitando o limite diário de envios.
FROM debian:bookworm-slim

ENV DEBIAN_FRONTEND=noninteractive

RUN echo "postfix postfix/main_mailer_type select No configuration" | debconf-set-selections \
    && apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates \
        libsasl2-modules \
        postfix \
        python3 \
        tzdata \
    && rm -rf /var/lib/apt/lists/* \
    && : > /etc/postfix/main.cf \
    && useradd --system --no-create-home --shell /usr/sbin/nologin mailquota \
    && mkdir -p /var/lib/mail-quota \
    && chown mailquota:mailquota /var/lib/mail-quota

COPY mail_quota.py /usr/local/lib/mail-quota/mail_quota.py
COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod 0755 /usr/local/bin/entrypoint.sh \
    && printf '#!/bin/sh\nexec /usr/bin/python3 /usr/local/lib/mail-quota/mail_quota.py "$@"\n' > /usr/local/bin/mail-quota \
    && chmod 0755 /usr/local/bin/mail-quota

EXPOSE 25

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD postfix status >/dev/null 2>&1 || exit 1

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
