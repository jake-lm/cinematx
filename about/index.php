<?php
// About is the last section of the front page now (v7/_about.php). Old links
// land on it. Temporary (302), so browsers don't remember it if this changes.
header('Location: /#about', true, 302);
