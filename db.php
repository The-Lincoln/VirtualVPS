<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function db(): PDO
{
    static $pdo;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (!is_dir(DATA_DIR) && !mkdir(DATA_DIR, 0750, true) && !is_dir(DATA_DIR)) {
        throw new RuntimeException('Unable to create the data directory.');
    }

    $isNew = !is_file(DB_PATH);
    $pdo = new PDO('sqlite:' . DB_PATH, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA journal_mode = WAL');

    if ($isNew) {
        initializeDatabase($pdo);
    }
    return $pdo;
}

function initializeDatabase(PDO $pdo): void
{
    $pdo->exec(<<<'SQL'
CREATE TABLE services (
    id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL UNIQUE,
    status TEXT NOT NULL DEFAULT 'stopped', port INTEGER,
    enabled INTEGER NOT NULL DEFAULT 1, memory_mb INTEGER NOT NULL DEFAULT 0,
    cpu_percent REAL NOT NULL DEFAULT 0, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE users (
    id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT NOT NULL UNIQUE,
    shell TEXT NOT NULL DEFAULT '/bin/bash', role TEXT NOT NULL DEFAULT 'user',
    disabled INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE firewall_rules (
    id INTEGER PRIMARY KEY AUTOINCREMENT, direction TEXT NOT NULL DEFAULT 'in',
    protocol TEXT NOT NULL DEFAULT 'tcp', port TEXT, source TEXT NOT NULL DEFAULT 'any',
    action TEXT NOT NULL DEFAULT 'allow', comment TEXT, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE cron_jobs (
    id INTEGER PRIMARY KEY AUTOINCREMENT, schedule TEXT NOT NULL, command TEXT NOT NULL,
    user TEXT NOT NULL DEFAULT 'root', active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE databases (
    id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL UNIQUE,
    engine TEXT NOT NULL DEFAULT 'sqlite', size_mb REAL NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE dns_records (
    id INTEGER PRIMARY KEY AUTOINCREMENT, host TEXT NOT NULL, type TEXT NOT NULL DEFAULT 'A',
    value TEXT NOT NULL, ttl INTEGER NOT NULL DEFAULT 3600, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT, level TEXT NOT NULL DEFAULT 'info',
    source TEXT NOT NULL DEFAULT 'system', message TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE settings (key TEXT PRIMARY KEY, value TEXT NOT NULL);
SQL);
    $pdo->beginTransaction();
    try {
        $service = $pdo->prepare('INSERT INTO services (name,status,port,enabled,memory_mb,cpu_percent) VALUES (?,?,?,?,?,?)');
        foreach ([
            ['sshd','running',22,1,12,0.3], ['nginx','running',80,1,48,1.2],
            ['php-fpm','running',9000,1,156,3.8], ['mysql','running',3306,1,512,6.4],
            ['cron','running',null,1,6,0.1], ['fail2ban','running',null,1,22,0.5],
            ['ufw','running',null,1,8,0.2], ['docker','stopped',2375,0,0,0.0],
        ] as $row) $service->execute($row);

        $user = $pdo->prepare('INSERT INTO users (username,shell,role) VALUES (?,?,?)');
        foreach ([['root','/bin/bash','admin'],['deploy','/bin/bash','user'],['monitor','/usr/sbin/nologin','readonly']] as $row) $user->execute($row);
        $rule = $pdo->prepare('INSERT INTO firewall_rules (direction,protocol,port,source,action,comment) VALUES (?,?,?,?,?,?)');
        foreach ([['in','tcp','22','any','allow','SSH'],['in','tcp','80,443','any','allow','HTTP/HTTPS'],['in','any',null,'any','deny','Default deny']] as $row) $rule->execute($row);
        $cron = $pdo->prepare('INSERT INTO cron_jobs (schedule,command,user,active) VALUES (?,?,?,?)');
        foreach ([['0 2 * * *','/usr/local/bin/backup.sh','root',1],['*/5 * * * *','/usr/local/bin/healthcheck.sh','monitor',1],['0 3 * * 0','apt-get -y autoremove','root',0]] as $row) $cron->execute($row);
        $database = $pdo->prepare('INSERT INTO databases (name,engine,size_mb) VALUES (?,?,?)');
        foreach ([['app_main','sqlite',12.4],['analytics','mysql',340.8]] as $row) $database->execute($row);
        $dns = $pdo->prepare('INSERT INTO dns_records (host,type,value,ttl) VALUES (?,?,?,?)');
        foreach ([['@','A','203.0.113.10',3600],['www','CNAME','@',3600],['@','MX','mail.example.com',3600],['@','TXT','v=spf1 include:_spf.example.com ~all',3600]] as $row) $dns->execute($row);
        $settings = $pdo->prepare('INSERT INTO settings (key,value) VALUES (?,?)');
        foreach ([
            'cpu_limit_cores'=>'4','memory_limit_mb'=>'4096','disk_limit_gb'=>'80',
            'bandwidth_tb'=>'2','ssh_port'=>'22','hostname'=>'vps-demo-01',
        ] as $key => $value) $settings->execute([$key,$value]);
        $pdo->prepare('INSERT INTO logs (level,source,message) VALUES (?,?,?)')
            ->execute(['info','system','VirtualVPS initialized with sample data']);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function logEvent(PDO $pdo, string $level, string $source, string $message): void
{
    $pdo->prepare('INSERT INTO logs (level,source,message) VALUES (?,?,?)')->execute([$level,$source,$message]);
}
