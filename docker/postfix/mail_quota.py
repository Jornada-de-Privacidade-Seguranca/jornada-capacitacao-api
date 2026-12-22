#!/usr/bin/env python3
"""Cota diária de envios do relay Postfix.

O provedor (Brevo) limita os e-mails por dia e conta cada destinatário como um
envio. Este script mantém essa contagem em SQLite e é usado de três formas:

- ``policy``: serviço de política do Postfix (spawn), consultado ao fim de cada
  mensagem recebida. Dentro da cota, a mensagem segue para a fila de entrega;
  com a cota esgotada, ela fica retida (HOLD) na fila, sem ser recusada.
- ``loop`` / ``release``: libera as mensagens retidas, da mais antiga para a mais
  nova, enquanto houver cota no dia (por exemplo, depois da virada do dia).
- ``status``: mostra o uso do dia e o tamanho das filas.

As configurações vêm de /etc/mail-quota.json, escrito pelo entrypoint a partir
das variáveis de ambiente do container.
"""

import json
import sqlite3
import subprocess
import sys
import time
from datetime import datetime
from zoneinfo import ZoneInfo

CONFIG_PATH = "/etc/mail-quota.json"


def load_config():
    with open(CONFIG_PATH, encoding="utf-8") as handle:
        config = json.load(handle)
    return {
        "daily_limit": int(config["daily_limit"]),
        "timezone": config["timezone"],
        "db_path": config["db_path"],
        "release_interval": int(config["release_interval"]),
    }


def today(config):
    return datetime.now(ZoneInfo(config["timezone"])).date().isoformat()


def connect(config):
    connection = sqlite3.connect(config["db_path"], timeout=30, isolation_level=None)
    connection.execute(
        "CREATE TABLE IF NOT EXISTS usage (day TEXT PRIMARY KEY, sent INTEGER NOT NULL)"
    )
    return connection


def used_today(connection, config):
    row = connection.execute(
        "SELECT sent FROM usage WHERE day = ?", (today(config),)
    ).fetchone()
    return row[0] if row else 0


def reserve(connection, config, recipients):
    """Reserva a cota para `recipients` envios. Devolve False se não couber."""
    recipients = max(recipients, 1)
    day = today(config)
    connection.execute("BEGIN IMMEDIATE")
    try:
        sent = used_today(connection, config)
        # Uma única mensagem maior que a cota inteira ficaria retida para sempre:
        # ela passa quando o dia ainda não tem nenhum envio
        fits = sent + recipients <= config["daily_limit"] or (
            sent == 0 and recipients > config["daily_limit"]
        )
        if fits:
            connection.execute(
                "INSERT INTO usage (day, sent) VALUES (?, ?) "
                "ON CONFLICT(day) DO UPDATE SET sent = sent + excluded.sent",
                (day, recipients),
            )
        connection.execute("COMMIT")
        return fits
    except Exception:
        connection.execute("ROLLBACK")
        raise


def log(message):
    stamp = datetime.now().strftime("%Y-%m-%dT%H:%M:%S")
    print(f"{stamp} mail-quota: {message}", flush=True)


def run_policy(config):
    """Protocolo de política do Postfix: atributos `nome=valor` até a linha vazia."""
    connection = connect(config)
    attributes = {}
    for raw_line in sys.stdin:
        line = raw_line.rstrip("\n")
        if line:
            name, _, value = line.partition("=")
            attributes[name] = value
            continue

        action = "DUNNO"
        if attributes.get("protocol_state") == "END-OF-MESSAGE":
            try:
                recipients = int(attributes.get("recipient_count") or 1)
            except ValueError:
                recipients = 1
            if not reserve(connection, config, recipients):
                action = (
                    f"HOLD cota diaria de {config['daily_limit']} envios atingida; "
                    "a mensagem sera enviada quando houver cota"
                )
        sys.stdout.write(f"action={action}\n\n")
        sys.stdout.flush()
        attributes = {}


def held_messages():
    """Mensagens da fila `hold`, da mais antiga para a mais nova."""
    output = subprocess.run(
        ["postqueue", "-j"], check=True, capture_output=True, text=True
    ).stdout
    messages = []
    for line in output.splitlines():
        if not line.strip():
            continue
        entry = json.loads(line)
        if entry.get("queue_name") == "hold":
            messages.append(entry)
    messages.sort(key=lambda entry: entry.get("arrival_time", 0))
    return messages


def run_release(config):
    held = held_messages()
    if not held:
        return 0
    connection = connect(config)
    released = 0
    for entry in held:
        recipients = len(entry.get("recipients") or []) or 1
        if not reserve(connection, config, recipients):
            break
        subprocess.run(["postsuper", "-H", entry["queue_id"]], check=True, capture_output=True)
        # postsuper -H devolve a mensagem à fila deferred, que só é revisitada a
        # cada queue_run_delay: a entrega é pedida logo em seguida
        subprocess.run(["postqueue", "-i", entry["queue_id"]], check=False, capture_output=True)
        released += 1
    remaining = len(held) - released
    log(
        f"liberadas {released} mensagens retidas; {remaining} continuam aguardando cota "
        f"({used_today(connection, config)}/{config['daily_limit']} hoje)"
    )
    return released


def run_loop(config):
    log(
        f"cota de {config['daily_limit']} envios por dia ({config['timezone']}); "
        f"verificando a fila retida a cada {config['release_interval']}s"
    )
    while True:
        try:
            run_release(config)
        except Exception as error:  # o loop não pode parar por uma falha isolada
            log(f"falha ao liberar mensagens retidas: {error}")
        time.sleep(config["release_interval"])


def queue_sizes():
    output = subprocess.run(
        ["postqueue", "-j"], check=True, capture_output=True, text=True
    ).stdout
    sizes = {}
    for line in output.splitlines():
        if line.strip():
            name = json.loads(line).get("queue_name", "?")
            sizes[name] = sizes.get(name, 0) + 1
    return sizes


def run_status(config):
    connection = connect(config)
    sent = used_today(connection, config)
    sizes = queue_sizes()
    print(f"Dia ({config['timezone']}): {today(config)}")
    print(f"Envios usados hoje: {sent}/{config['daily_limit']}")
    print(f"Retidas aguardando cota (hold): {sizes.get('hold', 0)}")
    print(f"Em entrega (active/incoming): {sizes.get('active', 0) + sizes.get('incoming', 0)}")
    print(f"Adiadas por falha temporaria (deferred): {sizes.get('deferred', 0)}")


def main():
    commands = {
        "policy": run_policy,
        "release": run_release,
        "loop": run_loop,
        "status": run_status,
    }
    if len(sys.argv) != 2 or sys.argv[1] not in commands:
        print(f"uso: mail-quota {{{'|'.join(commands)}}}", file=sys.stderr)
        return 2
    commands[sys.argv[1]](load_config())
    return 0


if __name__ == "__main__":
    sys.exit(main())
