#!/usr/bin/make -f
.PHONY: help install build serve

PACKAGE_NAME = ralph
PROJECT = ralph
PATH_PROJECT = $(DESTDIR)/var/www/$(PROJECT)
DEVELOPER_NAME  = "Karel Wintersky"
DEVELOPER_EMAIL = "karel.wintersky@yandex.ru"

help:
	@echo "usage: make [target]"
	@echo "  install  install application files into $(PATH_PROJECT) (for packaging)"
	@echo "  build    build .deb package"
	@echo "  serve    run PHP built-in server on 127.0.0.1:8080"

install:
	@echo "Installing $(PROJECT)..."
	install -d $(PATH_PROJECT)
	cp -a app public templates composer.json composer.lock ralph.yaml.dist admin_register.php LICENSE README.md $(PATH_PROJECT)/
	cp composer.json $(PATH_PROJECT)
	git rev-parse --short HEAD > $(PATH_PROJECT)/_version
	git log --oneline --format=%B -n 1 HEAD | head -n 1 >> $(PATH_PROJECT)/_version
	git log --oneline --format="%at" -n 1 HEAD | xargs -I{} date -d @{} +%Y-%m-%d >> $(PATH_PROJECT)/_version
	set -e && cd $(PATH_PROJECT)/ && composer install
	install -d $(PATH_PROJECT)/cache
	install -d $(PATH_PROJECT)/logs

update:		##@build Update project from GIT
	@echo Updating project from GIT
	git pull --no-rebase

build:		##@build Build project to DEB Package
	@echo Building project to DEB-package
	@dh_clean
	@composer install --no-dev --optimize-autoloader
	@dpkg-buildpackage -rfakeroot --no-sign
	@dh_clean

serve:
	php -S 127.0.0.1:8080 -t public

dchr: ##@development Publish release
	@dch --controlmaint --release --distribution unstable

dchv: ##@development Append release
	@export DEBEMAIL="$(DEVELOPER_EMAIL)" && \
	export DEBFULLNAME="$(DEVELOPER_NAME)" && \
	echo "$(YELLOW)------------------ Previous version header: ------------------$(GREEN)" && \
	head -n 3 debian/changelog && \
	echo "$(YELLOW)--------------------------------------------------------------$(RESET)" && \
	read -p "Next version: " VERSION && \
	dch --controlmaint -v $$VERSION

dchn: ##@development Initial create changelog file
	@export DEBEMAIL="$(DEVELOPER_EMAIL)" && \
	export DEBFULLNAME="$(DEVELOPER_NAME)" && \
	dch --create --package $(PACKAGE_NAME)


# ------------------------------------------------
# Add the following 'help' target to your makefile, add help text after each target name starting with '\#\#'
# A category can be added with @category
GREEN  := $(shell tput -Txterm setaf 2)
YELLOW := $(shell tput -Txterm setaf 3)
WHITE  := $(shell tput -Txterm setaf 7)
RESET  := $(shell tput -Txterm sgr0)
HELP_ACTION = \
	%help; while(<>) { push @{$$help{$$2 // 'options'}}, [$$1, $$3] if /^([a-zA-Z\-_]+)\s*:.*\#\#(?:@([a-zA-Z\-]+))?\s(.*)$$/ }; \
	print "usage: make [target]\n\n"; for (sort keys %help) { print "${WHITE}$$_:${RESET}\n"; \
	for (@{$$help{$$_}}) { $$sep = " " x (32 - length $$_->[0]); print "  ${YELLOW}$$_->[0]${RESET}$$sep${GREEN}$$_->[1]${RESET}\n"; }; \
	print "\n"; }

# -eof- #


