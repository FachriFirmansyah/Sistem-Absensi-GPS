<?php
require 'config/database.php';
$db = Database::getConnection();
$q = $db->query('DESCRIBE users');
print_r($q->fetchAll(PDO::FETCH_ASSOC));
