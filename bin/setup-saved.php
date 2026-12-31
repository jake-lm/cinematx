<?php
// Makes the table behind members' saved films. Run once per server; running it
// again changes nothing.   php bin/setup-saved.php
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/database.php';
$conn->exec("CREATE TABLE IF NOT EXISTS `saved_films` (
  `uid`    int NOT NULL,
  `k`      varchar(190) NOT NULL COMMENT 'IMDb id, or t: and the title; see ctx_film_key()',
  `n`      varchar(190) NOT NULL COMMENT 'the title alone, simplified',
  `title`  varchar(255) NOT NULL,
  `poster` varchar(500) DEFAULT NULL,
  `added`  int NOT NULL,
  `ends`   int NOT NULL DEFAULT 0 COMMENT 'last showing we knew of',
  `back`   int NOT NULL DEFAULT 0 COMMENT 'when it was last seen playing again',
  PRIMARY KEY (`uid`, `k`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "saved_films is ready.\n";
