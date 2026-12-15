#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"
MIGRATIONS_DIR="${PROJECT_ROOT}/migrations"

DB_PATH="${PROJECT_ROOT}/database.sqlite"
FRESH=0

usage() {
    cat <<'EOF'
Usage: ./scripts/init_db.sh [options] [chemin_sqlite]

Crée/met à jour la base SQLite depuis migrations/ et insère les données initiales.

Options:
  --fresh    Supprime la base existante avant de la recréer et d'insérer les données
  -h, --help Affiche cette aide
EOF
}

while [[ $# -gt 0 ]]; do
    case "$1" in
        --fresh)
            FRESH=1
            shift
            ;;
        -h|--help)
            usage
            exit 0
            ;;
        -*)
            echo "Erreur : option inconnue '$1'." >&2
            usage >&2
            exit 1
            ;;
        *)
            DB_PATH="$1"
            shift
            ;;
    esac
done

if ! command -v sqlite3 >/dev/null 2>&1; then
    echo "Erreur : sqlite3 est requis mais n'est pas installé." >&2
    exit 1
fi

if [[ ! -d "${MIGRATIONS_DIR}" ]]; then
    echo "Erreur : répertoire migrations/ introuvable (${MIGRATIONS_DIR})." >&2
    exit 1
fi

# Si .env définit DB_SQLITE_PATH et qu'aucun chemin explicite n'est passé via ENV
if [[ "${DB_PATH}" == "${PROJECT_ROOT}/database.sqlite" && -f "${PROJECT_ROOT}/.env" ]]; then
    ENV_DB_PATH="$(grep -E '^DB_SQLITE_PATH=' "${PROJECT_ROOT}/.env" | tail -n 1 | cut -d'=' -f2- | tr -d '\r' | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//" || true)"
    if [[ -n "${ENV_DB_PATH}" ]]; then
        if [[ "${ENV_DB_PATH}" = /* ]]; then
            DB_PATH="${ENV_DB_PATH}"
        else
            DB_PATH="${PROJECT_ROOT}/${ENV_DB_PATH}"
        fi
    fi
fi

mkdir -p "$(dirname "${DB_PATH}")"

if [[ "${FRESH}" -eq 1 && -f "${DB_PATH}" ]]; then
    echo "Suppression de la base existante : ${DB_PATH}"
    rm -f "${DB_PATH}"
fi

run_sql_file() {
    local file="$1"
    if [[ ! -f "${file}" ]]; then
        echo "Erreur : fichier SQL introuvable : ${file}" >&2
        exit 1
    fi
    sqlite3 "${DB_PATH}" < "${file}"
}

table_count() {
    local table="$1"
    sqlite3 "${DB_PATH}" "SELECT COUNT(*) FROM ${table};" 2>/dev/null || echo "0"
}

table_exists() {
    local table="$1"
    local found
    found="$(sqlite3 "${DB_PATH}" "SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='${table}';")"
    [[ "${found}" -gt 0 ]]
}

echo "Initialisation de la base SQLite : ${DB_PATH}"

# 1. Schéma principal et tables complémentaires
echo "-> Application du schéma (shema.sql)..."
run_sql_file "${MIGRATIONS_DIR}/shema.sql"

for schema_file in \
    "20261208110000_create_sales_orders.sql" \
    "20261209180600_create_order_status_history.sql" \
    "20261211110701_migration_mot_de_passe.sql" \
    "20261215103000_create_password_resets.sql"
do
    if [[ -f "${MIGRATIONS_DIR}/${schema_file}" ]]; then
        echo "-> Application de ${schema_file}..."
        run_sql_file "${MIGRATIONS_DIR}/${schema_file}"
    fi
done

if [[ -f "${MIGRATIONS_DIR}/20240803000000_create_posts.sql" ]]; then
    if ! table_exists "posts"; then
        echo "-> Application de 20240803000000_create_posts.sql..."
        run_sql_file "${MIGRATIONS_DIR}/20240803000000_create_posts.sql"
    else
        echo "-> Table posts déjà présente, migration ignorée."
    fi
fi

# 2. Insertion des données initiales (roles, categories, produits, stock initial)
if [[ -f "${MIGRATIONS_DIR}/seed.sql" ]]; then
    if [[ "$(table_count role)" -eq 0 && "$(table_count category)" -eq 0 && "$(table_count product)" -eq 0 ]]; then
        echo "-> Insertion des données initiales (seed.sql)..."
        run_sql_file "${MIGRATIONS_DIR}/seed.sql"
    else
        echo "-> Données de seed.sql déjà présentes, insertion ignorée."
    fi
fi

# 3. Insertion des clients de démonstration
if [[ -f "${MIGRATIONS_DIR}/seed2.sql" ]]; then
    if [[ "$(table_count customer)" -eq 0 ]]; then
        echo "-> Insertion des clients (seed2.sql)..."
        run_sql_file "${MIGRATIONS_DIR}/seed2.sql"
    else
        echo "-> Clients (seed2.sql) déjà présents, insertion ignorée."
    fi
fi

echo "Terminé ! Résumé des tables :"
sqlite3 "${DB_PATH}" "
SELECT 'role: ' || COUNT(*) FROM role
UNION ALL SELECT 'category: ' || COUNT(*) FROM category
UNION ALL SELECT 'product: ' || COUNT(*) FROM product
UNION ALL SELECT 'stock_movement: ' || COUNT(*) FROM stock_movement
UNION ALL SELECT 'customer: ' || COUNT(*) FROM customer
UNION ALL SELECT 'user: ' || COUNT(*) FROM user;
"
