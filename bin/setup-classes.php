<?php
// Makes the table behind classes people send in. Run once per server; running it
// again changes nothing.   php bin/setup-classes.php
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/database.php';
$conn->exec("CREATE TABLE IF NOT EXISTS `classes` (
  `id`       int NOT NULL AUTO_INCREMENT,
  `uid`      int NOT NULL DEFAULT 0 COMMENT '0 = not signed in',
  `title`    varchar(255) NOT NULL,
  `teacher`  varchar(255) NOT NULL COMMENT 'a person or a school',
  `location` varchar(255) NOT NULL,
  `starts`   int NOT NULL,
  `url`      varchar(500) NOT NULL COMMENT 'where to sign up',
  `stamp`    int NOT NULL,
  `active`   tinyint NOT NULL DEFAULT 2 COMMENT '1 public, 2 waiting, 3 not approved; as in events',
  PRIMARY KEY (`id`), KEY (`active`, `starts`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "classes is ready.\n";
