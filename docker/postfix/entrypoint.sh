#!/bin/sh
# Configura o Postfix como relay autenticado a partir das variáveis de ambiente
# e sobe o controle de cota diária junto com ele.
set -eu

RELAY_HOST="${POSTFIX_RELAY_HOST:-smtp-relay.brevo.com}"
RELAY_PORT="${POSTFIX_RELAY_PORT:-587}"
RELAY_USER="${POSTFIX_RELAY_USER:-}"
RELAY_PASSWORD="${POSTFIX_RELAY_PASSWORD:-}"
# encrypt: exige TLS no relay (Brevo). Use "none" só para testes locais (Mailpit).
RELAY_TLS="${POSTFIX_RELAY_TLS:-encrypt}"
DAILY_LIMIT="${MAIL_DAILY_LIMIT:-300}"
QUOTA_TIMEZONE="${MAIL_QUOTA_TIMEZONE:-UTC}"
RELEASE_INTERVAL="${MAIL_QUOTA_RELEASE_INTERVAL:-60}"
RATE_DELAY="${POSTFIX_RELAY_RATE_DELAY:-1s}"
CONCURRENCY="${POSTFIX_RELAY_CONCURRENCY:-2}"
MESSAGE_SIZE_LIMIT="${POSTFIX_MESSAGE_SIZE_LIMIT:-10240000}"
QUEUE_LIFETIME="${POSTFIX_QUEUE_LIFETIME:-2d}"
HOSTNAME_FQDN="${POSTFIX_HOSTNAME:-relay.jornada.local}"
# Só as redes privadas do Docker podem enviar. A porta 25 não é publicada no host.
MYNETWORKS="${POSTFIX_MYNETWORKS:-172.16.0.0/12 10.0.0.0/8 192.168.0.0/16}"
ALLOWED_SENDER_DOMAINS="${POSTFIX_ALLOWED_SENDER_DOMAINS:-}"

case "$DAILY_LIMIT" in
    ''|*[!0-9]*) echo "MAIL_DAILY_LIMIT deve ser um numero inteiro: '$DAILY_LIMIT'" >&2; exit 1 ;;
esac
if [ -n "$RELAY_USER" ] && [ -z "$RELAY_PASSWORD" ]; then
    echo "POSTFIX_RELAY_PASSWORD e obrigatorio quando POSTFIX_RELAY_USER esta definido" >&2
    exit 1
fi
if [ "$RELAY_TLS" != "none" ] && [ -z "$RELAY_USER" ]; then
    echo "Aviso: POSTFIX_RELAY_USER vazio; o Brevo recusa envios sem autenticacao." >&2
fi

postconf -e \
    "compatibility_level = 3.6" \
    "myhostname = ${HOSTNAME_FQDN}" \
    "myorigin = \$myhostname" \
    "mydestination =" \
    "local_transport = error:entrega local desativada" \
    "alias_maps =" \
    "alias_database =" \
    "inet_interfaces = all" \
    "inet_protocols = ipv4" \
    "mynetworks = 127.0.0.0/8 ${MYNETWORKS}" \
    "relayhost = [${RELAY_HOST}]:${RELAY_PORT}" \
    "smtpd_relay_restrictions = permit_mynetworks, reject" \
    "smtpd_recipient_restrictions = permit_mynetworks, reject" \
    "smtpd_end_of_data_restrictions = check_policy_service unix:private/mail-quota" \
    "mail-quota_time_limit = 3600s" \
    "smtpd_tls_security_level = none" \
    "disable_vrfy_command = yes" \
    "smtpd_banner = \$myhostname ESMTP" \
    "message_size_limit = ${MESSAGE_SIZE_LIMIT}" \
    "maximal_queue_lifetime = ${QUEUE_LIFETIME}" \
    "bounce_queue_lifetime = ${QUEUE_LIFETIME}" \
    "smtp_destination_concurrency_limit = ${CONCURRENCY}" \
    "smtp_destination_rate_delay = ${RATE_DELAY}" \
    "smtp_tls_security_level = ${RELAY_TLS}" \
    "smtp_tls_CAfile = /etc/ssl/certs/ca-certificates.crt" \
    "smtp_tls_loglevel = 1" \
    "maillog_file = /dev/stdout"

if [ -n "$RELAY_USER" ]; then
    umask 077
    printf '[%s]:%s %s:%s\n' "$RELAY_HOST" "$RELAY_PORT" "$RELAY_USER" "$RELAY_PASSWORD" \
        > /etc/postfix/sasl_passwd
    umask 022
    postconf -e \
        "smtp_sasl_auth_enable = yes" \
        "smtp_sasl_password_maps = texthash:/etc/postfix/sasl_passwd" \
        "smtp_sasl_security_options = noanonymous" \
        "smtp_sasl_tls_security_options = noanonymous"
else
    rm -f /etc/postfix/sasl_passwd
    postconf -e "smtp_sasl_auth_enable = no"
fi

# Remetentes aceitos: o Brevo só entrega a partir de remetentes validados na conta
if [ -n "$ALLOWED_SENDER_DOMAINS" ]; then
    : > /etc/postfix/sender_access
    for domain in $(echo "$ALLOWED_SENDER_DOMAINS" | tr ',' ' '); do
        printf '%s OK\n' "$domain" >> /etc/postfix/sender_access
    done
    postconf -e "smtpd_sender_restrictions = check_sender_access texthash:/etc/postfix/sender_access, reject"
else
    postconf -e "smtpd_sender_restrictions ="
fi

# Sem chroot: os serviços precisam do DNS e dos certificados do container
postconf -F '*/*/chroot = n'
postconf -M "postlog/unix-dgram=postlog unix-dgram n - n - 1 postlogd"
postconf -M "mail-quota/unix=mail-quota unix - n n - 0 spawn user=mailquota argv=/usr/bin/python3 /usr/local/lib/mail-quota/mail_quota.py policy"

cat > /etc/mail-quota.json <<EOF
{
  "daily_limit": ${DAILY_LIMIT},
  "timezone": "${QUOTA_TIMEZONE}",
  "db_path": "/var/lib/mail-quota/quota.db",
  "release_interval": ${RELEASE_INTERVAL}
}
EOF
chmod 0644 /etc/mail-quota.json
chown -R mailquota:mailquota /var/lib/mail-quota
# Cria o banco da cota com o usuário do serviço de política
su -s /bin/sh mailquota -c "/usr/local/bin/mail-quota status" >/dev/null 2>&1 || true

# O volume da fila pode vir de uma versão anterior da imagem
postfix set-permissions >/dev/null 2>&1 || true

echo "Relay para [${RELAY_HOST}]:${RELAY_PORT} (TLS: ${RELAY_TLS}); cota de ${DAILY_LIMIT} envios/dia (${QUOTA_TIMEZONE})."

/usr/local/bin/mail-quota loop &

exec postfix start-fg
