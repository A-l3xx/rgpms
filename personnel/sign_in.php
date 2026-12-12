<?php
// Dedicated entry point; authorization is verified by login.php and auth.php.
header('Location: ../login.php?as=personnel', true, 302);
exit;
