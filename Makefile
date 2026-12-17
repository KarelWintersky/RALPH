#!/usr/bin/make
.PHONY: help install build serve

PACKAGE_NAME = ralph
PROJECT = ralph
PATH_PROJECT = $(DESTDIR)/var/www/$(PROJECT)

help:
	@echo "usage: make [target]"
	@echo "  install  install application files into $(PATH_PROJECT) (for packaging)"
	@echo "  build    build .deb package"
	@echo "  serve    run PHP built-in server on 127.0.0.1:8080"

install:
	@echo "Installing $(PROJECT)..."
	install -d $(PATH_PROJECT)
	cp -a app public templates composer.json composer.lock ralph.yaml.dist admin_register.php LICENSE README.md $(PATH_PROJECT)/
	cp -rL vendor $(PATH_PROJECT)/vendor
	install -d $(PATH_PROJECT)/cache $(PATH_PROJECT)/logs

build:
	@dh_clean
	composer install --no-dev --optimize-autoloader --no-interaction
	dpkg-buildpackage -rfakeroot --no-sign
	@dh_clean

serve:
	php -S 127.0.0.1:8080 -t public
