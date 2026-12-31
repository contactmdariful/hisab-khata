<?php
// সার্ভারে একবার চলে: stdin থেকে ডাটাবেসের তথ্য নিয়ে storage/config.php বানায়। আগে থাকলে বদলায় না।
$dir = $argv[1];
$file = "$dir/storage/config.php";
if (is_file($file)) { echo "CONFIG_EXISTS\n"; exit(0); }
[$name, $user, $pass] = array_map(fn($l) => rtrim((string) $l, "\r\n"), [fgets(STDIN), fgets(STDIN), fgets(STDIN)]);
$cfg = [
    'dsn' => "mysql:host=localhost;dbname=$name;charset=utf8mb4",
    'db_user' => $user, 'db_pass' => $pass,
    'base_url' => 'https://hisabkhata.site',
    'secret' => bin2hex(random_bytes(32)),
];
try { new PDO($cfg['dsn'], $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); }
catch (Throwable $e) { echo 'DB_FAILED code=' . $e->getCode() . "\n"; exit(1); }
if (file_put_contents($file, "<?php\nreturn " . var_export($cfg, true) . ";\n") === false) { echo "WRITE_FAILED\n"; exit(1); }
chmod($file, 0640);
echo "CONFIG_WRITTEN\n";
