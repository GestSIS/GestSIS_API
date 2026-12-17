FROM php:8.6-cli

# pie remplace pecl, absent des images PHP depuis la 8.6
COPY --from=ghcr.io/php/pie:1.6.4-bin /pie /usr/bin/pie

# 6.4.0 : première version de phpredis qui compile avec PHP 8.6
ARG PHPREDIS_VERSION=6.4.0RC3

RUN apt-get update \
    && apt-get install -y --no-install-recommends zlib1g-dev libpng-dev libzip-dev libonig-dev \
    # fix pour pdftk
    && mkdir -p /usr/share/man/man1 \
    # dev
    && apt-get install -y --no-install-recommends wget vim zip git xz-utils \
    # gmp
    && apt-get install -y --no-install-recommends libgmp-dev \
    # pdftk
    && apt-get install -y --no-install-recommends default-jre-headless \
    libcommons-lang3-java libbcprov-java pdftk-java \
    # extensions php
    && docker-php-ext-install gd gmp mbstring pdo_mysql zip \
    # redis
    && apt-get install -y --no-install-recommends libtool unzip \
    && pie install --no-interaction phpredis/phpredis:${PHPREDIS_VERSION} \
    # clean up
    && apt-get autoremove -y \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* \
    ;

# node & npm
COPY --from=node:26 /usr/local/bin/node /usr/local/bin/node
COPY --from=node:26 /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

# composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# typst (hors de /app, masqué par le bind mount)
ARG TARGETARCH
ARG TYPST_VERSION=v0.15.1
ARG DM_FONTS_COMMIT=4412393b7d2de9fe7a92064c2dce9b5af5d7fd26
RUN set -e ; \
    case "$TARGETARCH" in \
    arm64) TYPST_ARCH=aarch64 ;; \
    *) TYPST_ARCH=x86_64 ;; \
    esac ; \
    mkdir -p /opt/typst/fonts /opt/typst/packages ; \
    wget -qO- "https://github.com/typst/typst/releases/download/${TYPST_VERSION}/typst-${TYPST_ARCH}-unknown-linux-musl.tar.xz" \
    | tar xJ -C /opt/typst --strip-components=1 ; \
    cd /opt/typst/fonts ; \
    wget -qO DMSans.ttf "https://github.com/googlefonts/dm-fonts/raw/${DM_FONTS_COMMIT}/Sans/fonts/variable/DMSans%5Bopsz,wght%5D.ttf" ; \
    wget -qO DMSans-Italic.ttf "https://github.com/googlefonts/dm-fonts/raw/${DM_FONTS_COMMIT}/Sans/fonts/variable/DMSans-Italic%5Bopsz,wght%5D.ttf" ; \
    wget -qO- "https://github.com/liberationfonts/liberation-fonts/files/7261482/liberation-fonts-ttf-2.1.5.tar.gz" \
    | tar xz --strip-components=1 liberation-fonts-ttf-2.1.5/LiberationSans-Regular.ttf liberation-fonts-ttf-2.1.5/LiberationSans-Bold.ttf

# Utilisateur non-root avec l'UID/GID de l'hôte : les fichiers créés dans le bind mount lui appartiennent
ARG UID=1000
ARG GID=1000
RUN groupadd -g $GID dev && useradd -m -u $UID -g $GID dev
USER dev

WORKDIR /app

RUN git config --global --add safe.directory /app

CMD [ "sh" ]
