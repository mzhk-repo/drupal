variable "TAG" {
  default = "local"
}

group "runtime" {
  targets = ["php", "nginx"]
}

group "validation" {
  targets = ["php-dev"]
}

group "security" {
  targets = ["php", "nginx", "php-dev"]
}

target "php" {
  context = "."
  dockerfile = "Dockerfile"
  target = "php"
  tags = ["ghcr.io/mzhk-repo/drupal-php:${TAG}"]
}

target "nginx" {
  context = "."
  dockerfile = "Dockerfile"
  target = "nginx"
  tags = ["ghcr.io/mzhk-repo/drupal-nginx:${TAG}"]
}

target "php-dev" {
  context = "."
  dockerfile = "Dockerfile"
  target = "php-dev"
  tags = ["ghcr.io/mzhk-repo/drupal-php-dev:${TAG}"]
}
