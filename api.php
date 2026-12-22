<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function respond(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function requestData(): array
{
    $data = json_decode((string)file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}

function requiredText(array $data, string $key, int $max = 255): string
{
    $value = trim((string)($data[$key] ?? ''));
    if ($value === '' || strlen($value) > $max) {
        throw new InvalidArgumentException("$key is required (maximum $max characters).");
    }
    return $value;
}

function rows(PDO $pdo, string $table): array
{
    $order = $table === 'services' ? 'name' : 'id DESC';
    return $pdo->query("SELECT * FROM $table ORDER BY $order")->fetchAll();
}

if (!isAuthenticated()) respond(['ok'=>false,'error'=>'Authentication required.'], 401);
if ($_SERVER['REQUEST_METHOD'] !== 'GET'
    && !hash_equals((string)$_SESSION['csrf_token'], (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) {
    respond(['ok'=>false,'error'=>'Invalid security token. Reload the page and try again.'], 403);
}

try {
    $pdo = db();
    $action = (string)($_GET['action'] ?? '');
    $d = $_SERVER['REQUEST_METHOD'] === 'GET' ? [] : requestData();
    switch ($action) {
        case 'overview':
            $services = rows($pdo, 'services');
            $settings = $pdo->query('SELECT key,value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
            $memory = array_sum(array_column($services, 'memory_mb'));
            $memLimit = max(1, (int)($settings['memory_limit_mb'] ?? 4096));
            $diskLimit = max(1, (float)($settings['disk_limit_gb'] ?? 80));
            respond(['ok'=>true,'host'=>[
                'hostname'=>$settings['hostname'] ?? 'vps-demo-01',
                'os'=>'Ubuntu 22.04 LTS (simulated)',
                'ip'=>$_SERVER['SERVER_ADDR'] ?? '127.0.0.1',
                'kernel'=>php_uname('r'),
            ],'metrics'=>[
                'cpu_percent'=>min(100,round(array_sum(array_column($services,'cpu_percent'))/max(1,(int)($settings['cpu_limit_cores']??4)),1)),
                'mem_used_mb'=>$memory,'mem_limit_mb'=>$memLimit,
                'disk_used_gb'=>round($diskLimit*.42,2),'disk_limit_gb'=>$diskLimit,
                'services_running'=>count(array_filter($services,fn($s)=>$s['status']==='running')),
                'services_total'=>count($services),
            ],'services'=>$services,'logs'=>$pdo->query('SELECT * FROM logs ORDER BY id DESC LIMIT 12')->fetchAll()]);

        case 'services.list': respond(['ok'=>true,'items'=>rows($pdo,'services')]);
        case 'services.action':
            $id=filter_var($d['id']??null,FILTER_VALIDATE_INT);$cmd=(string)($d['cmd']??'');
            if(!$id||!in_array($cmd,['start','stop','restart','enable','disable'],true))throw new InvalidArgumentException('Invalid service action.');
            $q=$pdo->prepare('SELECT * FROM services WHERE id=?');$q->execute([$id]);$svc=$q->fetch();
            if(!$svc)respond(['ok'=>false,'error'=>'Service not found.'],404);
            $status=in_array($cmd,['start','restart'],true)?'running':($cmd==='stop'?'stopped':$svc['status']);
            $enabled=$cmd==='enable'?1:($cmd==='disable'?0:$svc['enabled']);
            $pdo->prepare('UPDATE services SET status=?,enabled=?,updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$status,$enabled,$id]);
            logEvent($pdo,'info','services',"Service {$svc['name']} $cmd (simulated)");respond(['ok'=>true]);

        case 'users.list': respond(['ok'=>true,'items'=>rows($pdo,'users')]);
        case 'users.save':
            $name=requiredText($d,'username',32);$shell=(string)($d['shell']??'/bin/bash');$role=(string)($d['role']??'user');
            if(!preg_match('/^[a-z_][a-z0-9_-]{0,31}$/i',$name)||!in_array($shell,['/bin/bash','/bin/sh','/usr/sbin/nologin'],true)||!in_array($role,['admin','user','readonly'],true))throw new InvalidArgumentException('Invalid user details.');
            $id=filter_var($d['id']??null,FILTER_VALIDATE_INT);
            if($id){
                if($name==='root'&&!empty($d['disabled']))throw new InvalidArgumentException('The root demo account cannot be disabled.');
                $pdo->prepare('UPDATE users SET username=?,shell=?,role=?,disabled=? WHERE id=?')->execute([$name,$shell,$role,(int)!empty($d['disabled']),$id]);
                logEvent($pdo,'info','users',"Updated user $name (simulated)");
            }else{
                if($role==='admin')throw new InvalidArgumentException('New demo users cannot be granted the admin role.');
                $pdo->prepare('INSERT INTO users(username,shell,role) VALUES(?,?,?)')->execute([$name,$shell,$role]);
                logEvent($pdo,'info','users',"Created user $name (simulated)");
            }
            respond(['ok'=>true]);
        case 'users.delete':
            $id=(int)($d['id']??0);$q=$pdo->prepare('SELECT username FROM users WHERE id=?');$q->execute([$id]);$u=$q->fetch();
            if(!$u)respond(['ok'=>false,'error'=>'User not found.'],404);
            if($u['username']==='root')throw new InvalidArgumentException('Cannot delete the root demo account.');
            $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);logEvent($pdo,'warn','users',"Deleted user {$u['username']} (simulated)");respond(['ok'=>true]);

        case 'firewall.list': respond(['ok'=>true,'items'=>rows($pdo,'firewall_rules')]);
        case 'firewall.add':
            $direction=(string)($d['direction']??'in');$proto=(string)($d['protocol']??'tcp');$ruleAction=(string)($d['action']??'allow');$port=trim((string)($d['port']??''));
            if(!in_array($direction,['in','out'],true)||!in_array($proto,['tcp','udp','icmp','any'],true)||!in_array($ruleAction,['allow','deny'],true))throw new InvalidArgumentException('Invalid firewall rule.');
            if($port!==''&&!preg_match('/^\d{1,5}(?:,\d{1,5}|:\d{1,5})*$/',$port))throw new InvalidArgumentException('Invalid port list.');
            foreach(preg_split('/[,:]/',$port,-1,PREG_SPLIT_NO_EMPTY) as $p)if((int)$p<1||(int)$p>65535)throw new InvalidArgumentException('Ports must be between 1 and 65535.');
            $source=trim((string)($d['source']??'any'));$comment=trim((string)($d['comment']??''));
            if(strlen($source)>100||strlen($comment)>200)throw new InvalidArgumentException('Source or comment is too long.');
            $pdo->prepare('INSERT INTO firewall_rules(direction,protocol,port,source,action,comment) VALUES(?,?,?,?,?,?)')->execute([$direction,$proto,$port?:null,$source?:'any',$ruleAction,$comment?:null]);
            logEvent($pdo,'info','firewall',"Added simulated $ruleAction $proto rule");respond(['ok'=>true]);
        case 'firewall.delete':
            $pdo->prepare('DELETE FROM firewall_rules WHERE id=?')->execute([(int)($d['id']??0)]);logEvent($pdo,'warn','firewall','Deleted simulated firewall rule');respond(['ok'=>true]);

        case 'cron.list': respond(['ok'=>true,'items'=>rows($pdo,'cron_jobs')]);
        case 'cron.add':
            $schedule=requiredText($d,'schedule',100);$command=requiredText($d,'command',500);$user=requiredText($d,'user',32);
            if(!preg_match('/^[\d*\/,\-\s]+$/',$schedule)||count(preg_split('/\s+/',trim($schedule)))!==5)throw new InvalidArgumentException('Enter a five-field cron expression.');
            if(!preg_match('/^[a-z_][a-z0-9_-]{0,31}$/i',$user))throw new InvalidArgumentException('Invalid user name.');
            $pdo->prepare('INSERT INTO cron_jobs(schedule,command,user) VALUES(?,?,?)')->execute([$schedule,$command,$user]);logEvent($pdo,'info','cron',"Added simulated cron job: $schedule");respond(['ok'=>true]);
        case 'cron.toggle':
            $pdo->prepare('UPDATE cron_jobs SET active=1-active WHERE id=?')->execute([(int)($d['id']??0)]);respond(['ok'=>true]);
        case 'cron.delete':
            $pdo->prepare('DELETE FROM cron_jobs WHERE id=?')->execute([(int)($d['id']??0)]);logEvent($pdo,'warn','cron','Deleted simulated cron job');respond(['ok'=>true]);

        case 'databases.list': respond(['ok'=>true,'items'=>rows($pdo,'databases')]);
        case 'databases.add':
            $name=requiredText($d,'name',64);$engine=(string)($d['engine']??'sqlite');
            if(!preg_match('/^[a-z_][a-z0-9_]{0,63}$/i',$name)||!in_array($engine,['sqlite','mysql','postgres'],true))throw new InvalidArgumentException('Invalid database name or engine.');
            $pdo->prepare('INSERT INTO databases(name,engine,size_mb) VALUES(?,?,0)')->execute([$name,$engine]);logEvent($pdo,'info','databases',"Created simulated database $name");respond(['ok'=>true]);
        case 'databases.delete':
            $pdo->prepare('DELETE FROM databases WHERE id=?')->execute([(int)($d['id']??0)]);logEvent($pdo,'warn','databases','Deleted simulated database');respond(['ok'=>true]);

        case 'dns.list': respond(['ok'=>true,'items'=>rows($pdo,'dns_records')]);
        case 'dns.add':
            $host=requiredText($d,'host',253);$value=requiredText($d,'value',500);$type=(string)($d['type']??'A');$ttl=filter_var($d['ttl']??3600,FILTER_VALIDATE_INT);
            if(!in_array($type,['A','AAAA','CNAME','MX','TXT'],true)||$ttl===false||$ttl<60||$ttl>2147483647)throw new InvalidArgumentException('Invalid DNS type or TTL (minimum 60 seconds).');
            $pdo->prepare('INSERT INTO dns_records(host,type,value,ttl) VALUES(?,?,?,?)')->execute([$host,$type,$value,$ttl]);logEvent($pdo,'info','dns',"Added simulated $type record for $host");respond(['ok'=>true]);
        case 'dns.delete':
            $pdo->prepare('DELETE FROM dns_records WHERE id=?')->execute([(int)($d['id']??0)]);logEvent($pdo,'warn','dns','Deleted simulated DNS record');respond(['ok'=>true]);

        case 'logs.list':
            $limit=min(200,max(10,(int)($_GET['limit']??50)));$q=$pdo->prepare('SELECT * FROM logs ORDER BY id DESC LIMIT ?');$q->bindValue(1,$limit,PDO::PARAM_INT);$q->execute();respond(['ok'=>true,'items'=>$q->fetchAll()]);
        case 'settings.get': respond(['ok'=>true,'items'=>$pdo->query('SELECT key,value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR)]);
        case 'settings.save':
            $limits=['cpu_limit_cores'=>[1,128],'memory_limit_mb'=>[128,1048576],'disk_limit_gb'=>[10,100000],'bandwidth_tb'=>[1,10000],'ssh_port'=>[1,65535]];
            $q=$pdo->prepare('INSERT INTO settings(key,value) VALUES(?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value');
            foreach($limits as $key=>[$min,$max])if(isset($d[$key])){$value=filter_var($d[$key],FILTER_VALIDATE_INT);if($value===false||$value<$min||$value>$max)throw new InvalidArgumentException("Invalid value for $key.");$q->execute([$key,(string)$value]);}
            if(isset($d['hostname'])){$host=requiredText($d,'hostname',253);if(!preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/i',$host))throw new InvalidArgumentException('Invalid hostname.');$q->execute(['hostname',$host]);}
            logEvent($pdo,'info','settings','Updated simulated VPS limits');respond(['ok'=>true]);
        default: respond(['ok'=>false,'error'=>'Unknown action.'],404);
    }
} catch (InvalidArgumentException $e) {
    respond(['ok'=>false,'error'=>$e->getMessage()],400);
} catch (PDOException $e) {
    error_log('VirtualVPS database error: '.$e->getMessage());
    respond(['ok'=>false,'error'=>str_contains($e->getMessage(),'UNIQUE')?'That value already exists.':'The database request failed.'],409);
} catch (Throwable $e) {
    error_log('VirtualVPS API error: '.$e->getMessage());
    respond(['ok'=>false,'error'=>'The request could not be completed.'],500);
}
