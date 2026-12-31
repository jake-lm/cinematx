<?php
// Makes the table behind the form in About. Run once per server; running it again
// changes nothing.   php bin/setup-messages.php
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/database.php';
$conn->exec("CREATE TABLE IF NOT EXISTS `messages` (
  `id`    int NOT NULL AUTO_INCREMENT,
  `uid`   int NOT NULL DEFAULT 0 COMMENT '0 = not signed in',
  `email` varchar(255) DEFAULT NULL COMMENT 'only if they want an answer',
  `body`  text NOT NULL,
  `stamp` int NOT NULL,
  `done`  tinyint NOT NULL DEFAULT 0 COMMENT '1 once an admin has dealt with it',
  PRIMARY KEY (`id`), KEY (`done`, `stamp`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "messages is ready.\n";
