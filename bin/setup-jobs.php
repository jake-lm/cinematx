<?php
// Makes the table behind the job board. Run once per server; running it again changes
// nothing.   php bin/setup-jobs.php
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/database.php';
$conn->exec("CREATE TABLE IF NOT EXISTS `jobs` (
  `id`     int NOT NULL AUTO_INCREMENT,
  `uid`    int NOT NULL,
  `title`  varchar(120) NOT NULL,
  `kind`   varchar(20) NOT NULL COMMENT 'a key of JOB_KINDS, v7/jobs.php',
  `paid`   tinyint NOT NULL COMMENT '1 paid, 0 not',
  `rate`   varchar(80) DEFAULT NULL,
  `place`  varchar(120) NOT NULL,
  `dates`  varchar(120) DEFAULT NULL,
  `body`   text NOT NULL,
  `reach`  varchar(255) NOT NULL COMMENT 'an email or a link, shown to signed-in members only',
  `until`  int NOT NULL COMMENT 'comes down by itself after this',
  `stamp`  int NOT NULL,
  `edited` int DEFAULT NULL,
  `active` tinyint NOT NULL DEFAULT 2 COMMENT '1 public, 2 waiting, 3 not approved, as in events; 4 taken down by its poster',
  PRIMARY KEY (`id`), KEY (`active`, `until`), KEY (`uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "jobs is ready.\n";
