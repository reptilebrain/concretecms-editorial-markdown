<?php

$db = new PDO('mysql:host=127.0.0.1;dbname=markdown_ci', 'markdown_ci', getenv('MARIADB_PASSWORD'));

function sql(): int
{
    global $db;

    return (int) $db->query("SHOW GLOBAL STATUS LIKE 'Questions'")->fetch()[1];
}

function cpu(): int
{
    return (int) explode(' ', file_get_contents('/sys/fs/cgroup/cpu.stat'))[1];
}
