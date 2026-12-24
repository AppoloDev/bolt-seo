cscheck:
	vendor/bin/ecs check
	vendor/bin/phpstan --memory-limit=1G analyse src

csfix:
	vendor/bin/ecs check --fix
	vendor/bin/phpstan --memory-limit=1G analyse src
