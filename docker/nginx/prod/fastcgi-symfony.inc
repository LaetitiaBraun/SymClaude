# Transmission au contrôleur frontal Symfony (php-fpm, port 9000 du service « php »).
# nginx parle FastCGI directement au client : REMOTE_ADDR est l'IP réelle et HTTPS=on est transmis par
# fastcgi_params. Aucun proxy HTTP entre le client et Symfony : TRUSTED_PROXIES reste vide.
fastcgi_pass php:9000;
include fastcgi_params;
fastcgi_param SCRIPT_FILENAME $realpath_root/index.php;
fastcgi_param SCRIPT_NAME /index.php;
fastcgi_param DOCUMENT_ROOT $realpath_root;
fastcgi_read_timeout 60s;
# Neutralise l'en-tête de requête « Proxy: » (vulnérabilité « httpoxy » : fastcgi_params le transmet sous HTTP_PROXY,
# que certaines bibliothèques HTTP lisent comme variable d'environnement de proxy).
fastcgi_param HTTP_PROXY "";
