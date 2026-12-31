<?php
// Gets the members' tables ready for open sign-up: what an account has confirmed and
// chosen to show, and the links sent by email. Run once per server, before the code
// that needs it goes live; running it again changes nothing.   php bin/setup-members.php
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/database.php';

$has = array_column($conn->query("SHOW COLUMNS FROM `users`")->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('confirmed', $has, true)) {
    $conn->exec("ALTER TABLE `users` ADD `confirmed` int DEFAULT NULL COMMENT 'when they followed the link we emailed; null until then'");
    // Everyone here already came in on an access code.
    echo $conn->exec("UPDATE `users` SET confirmed = COALESCE(sign_date, UNIX_TIMESTAMP())"), " existing members count as confirmed.\n";
}
foreach ([
    'bio'          => "varchar(400) DEFAULT NULL",
    'show_contact' => "tinyint NOT NULL DEFAULT 0 COMMENT '1 lets other members see their email and phone'",
    'show_saved'   => "tinyint NOT NULL DEFAULT 0 COMMENT '1 lets other members see their saved films'",
    'faves'        => "text DEFAULT NULL COMMENT 'the favorite films they picked, as JSON; null until they do'",
] as $col => $type) if (!in_array($col, $has, true)) $conn->exec("ALTER TABLE `users` ADD `$col` $type");

// Two sign-ups at the same moment could otherwise both take one address.
$keys = array_column($conn->query("SHOW INDEX FROM `users`")->fetchAll(PDO::FETCH_ASSOC), 'Key_name');
if (!in_array('one_email', $keys, true)) {
    $twice = $conn->query("SELECT email FROM `users` GROUP BY email HAVING COUNT(*) > 1")->fetchAll(PDO::FETCH_COLUMN);
    if ($twice) echo count($twice), " address(es) have more than one account. Sort those out, then run this again.\n";
    else $conn->exec("ALTER TABLE `users` ADD UNIQUE KEY `one_email` (`email`)");
}

$conn->exec("CREATE TABLE IF NOT EXISTS `email_links` (
  `hash`    char(64) NOT NULL COMMENT 'sha256 of what is in the link, so reading this table is no use',
  `uid`     int NOT NULL,
  `expires` int NOT NULL,
  PRIMARY KEY (`hash`), KEY (`uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "members is ready.\n";
