{
  description = "Darkwood Navi — shared PHP development shells and optional examples";

  inputs = {
    nixpkgs.url = "github:NixOS/nixpkgs/5845f98838c97f955775009bea141c8e442b692c";
    flake-parts.url = "github:hercules-ci/flake-parts/c9afaba3dfa4085dbd2ccb38dfade5141e33d9d4";
    systems.url = "github:nix-systems/default";
  };

  outputs = inputs@{ self, flake-parts, systems, ... }: flake-parts.lib.mkFlake { inherit inputs; } {
    systems = import systems;
    flake.lib.mkPhpShell = import ./shell.nix;

    perSystem = { config, self', inputs', pkgs, system, lib, ... }:
      let
        php = pkgs.php86;
        mkPhpShell = import ./shell.nix;
      in
      {
        _module.args.pkgs = import self.inputs.nixpkgs {
          inherit system;
          config.allowUnfree = true;
        };

        devShells = {
          default = mkPhpShell { inherit pkgs; };
          php85 = mkPhpShell { inherit pkgs; php = pkgs.php85; };
          quality = mkPhpShell {
            inherit pkgs;
            withQualityTools = true;
          };
        };

        checks = {
          inherit (self'.packages) drupal satis symfony-demo;
        };

        packages = {
          php86 = pkgs.php86;
          php85 = pkgs.php85;
          composer = php.packages.composer;
          satis = php.buildComposerProject {
            pname = "satis";
            version = "3.0.0-dev";

            src = pkgs.fetchFromGitHub {
              owner = "composer";
              repo = "satis";
              rev = "23fdf4c1893567c6e46a2cc7fcc868b913f03b28";
              hash = "sha256-UMf9/UQl7lK+AG58lBBFkJMpklooWJ4vpAX5ibciFJI=";
            };

            vendorHash = "sha256-YA5UIlGhRVdkz+NFiujGRkb9Zx8Up4IEOmco1rEOkGk=";

            meta.mainProgram = "satis";
          };

          drupal = (php.buildComposerProject {
            pname = "drupal";
            version = "11.0.0-dev";

            src = pkgs.fetchFromGitHub {
              owner = "drupal";
              repo = "drupal";
              rev = "72e7c019993f7d8491de277c66f40354a0967b00";
              hash = "sha256-nrR+jj8wCTN2RLWxik19emEGyVqzoBiUo6aAfNQZG8Q=";
            };

            vendorHash = "sha256-39cCLG4x8/C9XZG2sOCpxO1HUsqt3DduCMMIxPCursw=";
          }).overrideAttrs (previous: {
            # Drupal's path repositories refer to its own sources. Materialize
            # those three packages before the offline repository is sealed.
            composerRepository = previous.composerRepository.overrideAttrs {
              preFixup = ''
                copyLocal() {
                  test -L "$out/drupal/$1/11.x-dev"
                  unlink "$out/drupal/$1/11.x-dev"
                  cp -R "$src/$2" "$out/drupal/$1/11.x-dev"
                }
                copyLocal core core
                copyLocal core-project-message composer/Plugin/ProjectMessage
                copyLocal core-vendor-hardening composer/Plugin/VendorHardening
              '';
            };
          });

          symfony-demo-image = pkgs.dockerTools.buildLayeredImage {
            name = self'.packages.symfony-demo.pname;
            tag = "latest";

            contents =
              let
                caddyFile = pkgs.writeText "Caddyfile" ''
                  {
                      email mathieu@darkwood.fr
                  }

                  :80 {
                      root * /app/public
                      log
                      encode gzip
                      php_fastcgi 127.0.0.1:9000
                      file_server
                  }

                  :443 {
                      root * /app/public
                      log
                      encode gzip
                      php_fastcgi 127.0.0.1:9000
                      file_server
                      tls internal {
                          on_demand
                      }
                  }
                '';
              in
              [
                php
                pkgs.caddy
                pkgs.fakeNss
                (pkgs.writeScriptBin "start-server" ''
                  #!${pkgs.runtimeShell}
                  php-fpm -D -y /etc/php-fpm.d/www.conf.default
                  caddy run --adapter caddyfile --config ${caddyFile}
                '')
              ];

            extraCommands = ''
              ln -s ${self'.packages.symfony-demo}/share/php/${self'.packages.symfony-demo.pname}/ app
              mkdir -p tmp
              chmod -R 777 tmp
              cp ${self'.packages.symfony-demo}/share/php/${self'.packages.symfony-demo.pname}/data/database.sqlite tmp/database.sqlite
              chmod +w tmp/database.sqlite
            '';

            config = {
              Cmd = [ "start-server" ];
              ExposedPorts = {
                "80/tcp" = { };
                "443/tcp" = { };
              };
            };
          };

          symfony-demo = php.buildComposerProject {
            pname = "symfony-demo";
            version = "1.0.0";

            src = pkgs.fetchFromGitHub {
              owner = "symfony";
              repo = "demo";
              rev = "e8a754777bd400ecf87e8c6eeea8569d4846d357";
              hash = "sha256-ZG0O8O4X5t/GkAVKhcedd3P7WXYiZ0asMddX1XfUVR4=";
            };

            # Build the runnable demo without the development-only PHPStan installer.
            composerNoDev = true;
            composerNoPlugins = false;

            preInstall = ''
              ls -la
            '';

            vendorHash = "sha256-Nv9pRQJ2Iij1IxPNcCk732Q79FWB/ARJRvjPVVyLMEc=";
          };

        };

        apps = {
            symfony-demo = {
              type = "app";
              program = lib.getExe (pkgs.writeShellApplication {
                name = "php-symfony-demo";

                runtimeInputs = [
                  php
                ];

                text = ''
                  APP_CACHE_DIR=$(mktemp -u)/cache
                  APP_LOG_DIR=$APP_CACHE_DIR/log
                  DATABASE_URL=sqlite:///$APP_CACHE_DIR/database.sqlite

                  export APP_CACHE_DIR
                  export APP_LOG_DIR
                  export DATABASE_URL

                  mkdir -p "$APP_CACHE_DIR"
                  mkdir -p "$APP_LOG_DIR"

                  cp -f ${self'.packages.symfony-demo}/share/php/symfony-demo/data/database.sqlite "$APP_CACHE_DIR"/database.sqlite
                  chmod +w "$APP_CACHE_DIR"/database.sqlite

                  ${lib.getExe pkgs.symfony-cli} serve --document-root ${self'.packages.symfony-demo}/share/php/symfony-demo/public --allow-http
                '';
              });
            };

            # nix run .#satis -- --version
            satis = {
              type = "app";
              program = lib.getExe (pkgs.writeShellApplication {
                name = "satis";

                text = ''
                  ${lib.getExe self'.packages.satis} "$@"
                '';
              });
            };

            # nix run .#composer -- --version
            composer = {
              type = "app";
              program = lib.getExe (pkgs.writeShellApplication {
                name = "composer";

                runtimeInputs = [
                  php
                  php.packages.composer
                ];

                text = ''
                  ${lib.getExe php.packages.composer} "$@"
                '';
              });
            };

            # nix run .#grumphp -- --version
            grumphp = {
              type = "app";
              program = lib.getExe (pkgs.writeShellApplication {
                name = "grumphp";

                runtimeInputs = [
                  php
                ];

                text = ''
                  ${lib.getExe php.packages.grumphp} "$@"
                '';
              });
            };

            # nix run .#phpunit -- --version
            phpunit = {
              type = "app";
              program = lib.getExe (pkgs.writeShellApplication {
                name = "phpunit";

                runtimeInputs = [
                  php
                ];

                text = ''
                  ${lib.getExe pkgs.phpunit} "$@"
                '';
              });
            };

            # nix run .#phpstan -- --version
            phpstan = {
              type = "app";
              program = lib.getExe (pkgs.writeShellApplication {
                name = "phpstan";

                runtimeInputs = [
                  php
                  pkgs.phpstan
                ];

                text = ''
                  ${lib.getExe pkgs.phpstan} "$@"
                '';
              });
            };

            # nix run .#psalm -- --version
            psalm = {
              type = "app";
              program = lib.getExe (pkgs.writeShellApplication {
                name = "psalm";

                runtimeInputs = [
                  php
                  php.packages.psalm
                ];

                text = ''
                  ${lib.getExe php.packages.psalm} "$@"
                '';
              });
            };
        };
      };
  };
}
