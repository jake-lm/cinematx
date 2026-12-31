<?php
// Makes the table behind members' own films. Run once per server; running it
// again changes nothing.   php bin/setup-member-films.php
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/database.php';
$conn->exec("CREATE TABLE IF NOT EXISTS `member_films` (
  `id`     int NOT NULL AUTO_INCREMENT,
  `uid`    int NOT NULL,
  `title`  varchar(255) NOT NULL,
  `year`   smallint DEFAULT NULL,
  `did`    varchar(120) DEFAULT NULL COMMENT 'what they did on it',
  `url`    varchar(500) DEFAULT NULL COMMENT 'where to watch it',
  `about`  varchar(400) DEFAULT NULL,
  `still`  varchar(80) DEFAULT NULL COMMENT 'in uploads/films',
  `stamp`  int NOT NULL,
  `edited` int DEFAULT NULL,
  `picked` int DEFAULT NULL COMMENT 'when it went on the front page',
  `active` tinyint NOT NULL DEFAULT 1 COMMENT '0 hidden by an admin',
  PRIMARY KEY (`id`), KEY (`uid`), KEY (`picked`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "member_films is ready.\n";
