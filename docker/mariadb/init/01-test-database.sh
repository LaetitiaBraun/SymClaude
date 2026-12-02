#!/bin/bash
# Script d'initialisation MariaDB (exécuté uniquement sur un volume vierge, par l'entrypoint de l'image).
# Accorde à l'utilisateur applicatif les droits sur les bases de test : en environnement test,
# Doctrine ajoute le suffixe « _test » (et « _<jeton> » avec ParaTest) au nom de la base.
# Un .sh (et non un .sql) est utilisé pour suivre les variables MARIADB_DATABASE / MARIADB_USER
# (DB_NAME / DB_USER dans compose.yaml). Fichier sourcé par l'entrypoint : docker_process_sql y est défini.
# Idempotent : GRANT peut être rejoué sans effet de bord.

# Échappe « _ » et « % » du nom de base pour que le GRANT ne s'applique pas à d'autres bases.
db_escaped="${MARIADB_DATABASE//_/\\_}"
db_escaped="${db_escaped//%/\\%}"

# Motif « <base>\_test% » : couvre app_test, app_test1, app_test2 (ParaTest)...
docker_process_sql <<-EOSQL
	GRANT ALL PRIVILEGES ON \`${db_escaped}\\_test%\`.* TO '${MARIADB_USER}'@'%';
	FLUSH PRIVILEGES;
EOSQL
