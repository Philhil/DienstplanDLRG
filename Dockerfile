# Runtime images: PHP, nginx and supervisor. The application itself is mounted, see docs/docker.md
#   dev         docker-compose.yaml
#   production  docker-compose.production.yaml
FROM php:8.5-fpm-trixie AS base

ARG CUSTOM_CA_CERT_B64=
ARG HTTP_PROXY=
ARG HTTPS_PROXY=
ARG NO_PROXY=

ENV HTTP_PROXY=${HTTP_PROXY} \
	HTTPS_PROXY=${HTTPS_PROXY} \
	NO_PROXY=${NO_PROXY} \
	http_proxy=${HTTP_PROXY} \
	https_proxy=${HTTPS_PROXY} \
	no_proxy=${NO_PROXY}

RUN set -eux; \
	if [ -n "$CUSTOM_CA_CERT_B64" ]; then \
		echo "$CUSTOM_CA_CERT_B64" | base64 -d > /usr/local/share/ca-certificates/custom-root-ca.crt; \
		update-ca-certificates; \
	fi; \
	if [ -n "$HTTP_PROXY" ] || [ -n "$HTTPS_PROXY" ]; then \
		{ \
			[ -n "$HTTP_PROXY" ] && echo "Acquire::http::Proxy \"$HTTP_PROXY\";"; \
			[ -n "$HTTPS_PROXY" ] && echo "Acquire::https::Proxy \"$HTTPS_PROXY\";"; \
		} > /etc/apt/apt.conf.d/01proxy; \
	fi

# The upgrade brings security fixes which are newer than the PHP base image
RUN apt-get update \
	&& apt-get upgrade -y \
	&& apt-get install -y --no-install-recommends \
		ca-certificates \
		unzip \
		libzip-dev \
		libonig-dev \
		libicu-dev \
		libpng-dev \
		libjpeg62-turbo-dev \
		libfreetype6-dev \
		default-mysql-client \
		nginx \
		supervisor \
	&& docker-php-ext-configure gd --with-freetype --with-jpeg \
	&& docker-php-ext-install -j"$(nproc)" pdo_mysql mbstring zip intl gd pcntl \
	&& rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY docker/supervisord.conf /etc/supervisor/supervisord.conf
COPY docker/mariadb-client.cnf /etc/mysql/mariadb.conf.d/99-app.cnf
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-app.ini
# has to be read after zz-docker.conf of the base image
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zzz-app.conf
COPY docker/entrypoint.sh /usr/local/bin/entrypoint
# compared with the version the application needs, see docker/check-runtime.php
COPY docker/runtime-version /etc/runtime-version
RUN chmod +x /usr/local/bin/entrypoint

# The user has no home directory, composer and tinker need a writable one
ENV COMPOSER_HOME=/tmp/composer \
	XDG_CONFIG_HOME=/tmp

WORKDIR /var/www/html

# Never root. The compose files replace it (APP_UID, APP_GID)
USER www-data

EXPOSE 8080

# php-fpm uses SIGQUIT, queue worker and scheduler only know SIGTERM
STOPSIGNAL SIGTERM

ENTRYPOINT ["entrypoint"]
CMD ["supervisord", "-c", "/etc/supervisor/supervisord.conf"]


FROM base AS dev

USER root
RUN apt-get update \
	&& apt-get install -y --no-install-recommends git \
	&& rm -rf /var/lib/apt/lists/* \
	&& cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"
# queue worker and scheduler run in the same container
COPY docker/supervisord-dev.conf /etc/supervisor/conf.d/dev.conf
ENV CONTAINER_MODE=dev
USER www-data


FROM base AS production

USER root
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php-production.ini /usr/local/etc/php/conf.d/zzz-production.ini
ENV CONTAINER_MODE=production
USER www-data
