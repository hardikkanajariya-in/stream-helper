<?php
declare(strict_types=1);
require_once __DIR__ . '/helpers.php';
ensure_runtime_dirs();

$action = $argv[1] ?? '';
function cli_out(string $msg): void { echo $msg . PHP_EOL; }
function set_status(array $data): void { write_json_file(STORAGE_STATUS_FILE, $data + ['updated_at'=>date('c')]); }
function get_path_arg(array $argv, int $idx, string $default='/'): string { return base64_decode($argv[$idx] ?? '') ?: $default; }

switch ($action) {
    case 'create_service':
        $id = $argv[2] ?? '';
        $stream = stream_by_id($id);
        if (!$stream) { cli_out('Stream not found'); exit(1); }
        $dir = YOUTUBE_STREAMS . '/' . $id;
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        $script = $dir . '/start.sh';
        file_put_contents($script, shell_script_for_stream($stream)); chmod($script, 0755);
        $unitFile = '/etc/systemd/system/' . $stream['service_name'];
        file_put_contents($unitFile, systemd_unit_for_stream($stream));
        exec('systemctl daemon-reload 2>&1', $out, $code); cli_out(implode("\n", $out));
        exec('systemctl enable ' . escapeshellarg($stream['service_name']) . ' 2>&1', $out2, $code2); cli_out(implode("\n", $out2));
        exit(($code === 0 && $code2 === 0) ? 0 : 1);

    case 'storage_scan':
        $path = normalize_path(get_path_arg($argv, 2, '/')) ?: '/';
        if (!file_exists($path) || !is_dir($path)) { cli_out('Invalid directory'); exit(1); }
        $pid = getmypid();
        set_status(['state'=>'running','pid'=>$pid,'path'=>$path,'percent'=>5,'message'=>'Starting scan']);
        $result = ['path'=>$path,'items'=>[],'scanned_at'=>date('c')];
        $largeFiles = [];
        $excludes = '';
        foreach (STORAGE_SKIP_PATHS as $skip) $excludes .= ' --exclude=' . escapeshellarg($skip);
        $cmd = 'nice -n 15 ionice -c2 -n7 du -x -B1 --max-depth=' . (int)STORAGE_MAX_DEPTH . ' ' . $excludes . ' ' . escapeshellarg($path) . ' 2>/dev/null';
        set_status(['state'=>'running','pid'=>$pid,'path'=>$path,'percent'=>20,'message'=>'Scanning folders']);
        exec($cmd, $lines, $code);
        $items=[];
        foreach($lines as $line){
            if(!preg_match('/^(\d+)\s+(.+)$/',$line,$m)) continue;
            $bytes=(float)$m[1]; $p=$m[2];
            if($p===$path) continue;
            $items[]=['path'=>$p,'bytes'=>$bytes,'human'=>bytes_human($bytes),'type'=>is_dir($p)?'dir':'file','protected'=>is_protected_path($p),'delete_allowed'=>is_delete_allowed($p)];
        }
        usort($items, fn($a,$b)=>$b['bytes']<=>$a['bytes']);
        $result['items']=$items;
        write_json_file(STORAGE_RESULT_FILE, $result);
        set_status(['state'=>'running','pid'=>$pid,'path'=>$path,'percent'=>75,'message'=>'Finding large files']);
        $findExclude = '';
        foreach(STORAGE_SKIP_PATHS as $skip) $findExclude .= ' ! -path ' . escapeshellarg(rtrim($skip,'/').'/*');
        $min = (int)STORAGE_LARGE_FILE_MIN_MB . 'M';
        $findCmd = 'nice -n 15 ionice -c2 -n7 find ' . escapeshellarg($path) . ' -xdev -type f -size +' . escapeshellarg($min) . $findExclude . ' -printf "%s %p\n" 2>/dev/null | sort -nr | head -80';
        exec($findCmd, $flines, $fcode);
        foreach($flines as $line){ if(!preg_match('/^(\d+)\s+(.+)$/',$line,$m)) continue; $p=$m[2]; $bytes=(float)$m[1]; $largeFiles[]=['path'=>$p,'bytes'=>$bytes,'human'=>bytes_human($bytes),'type'=>'file','protected'=>is_protected_path($p),'delete_allowed'=>is_delete_allowed($p)]; }
        write_json_file(STORAGE_LARGE_FILES_FILE, $largeFiles);
        set_status(['state'=>'done','pid'=>null,'path'=>$path,'percent'=>100,'message'=>'Scan completed','folder_count'=>count($items),'large_file_count'=>count($largeFiles)]);
        cli_out('Scan completed'); exit(0);

    case 'stop_storage_scan':
        $st=read_json_file(STORAGE_STATUS_FILE,[]); $pid=(int)($st['pid']??0);
        if($pid>0){ exec('kill ' . (int)$pid . ' 2>&1', $out, $code); set_status(['state'=>'stopped','pid'=>null,'path'=>$st['path']??'/','percent'=>$st['percent']??0,'message'=>'Scan stopped by user']); cli_out('Stopped scan'); exit(0); }
        cli_out('No active scan'); exit(0);

    case 'delete_path':
        $path=normalize_path(get_path_arg($argv,2,''));
        if(!is_delete_allowed($path)){ cli_out('Delete blocked or path not allowed: '.$path); exit(1); }
        if(is_dir($path)) { exec('rm -rf -- ' . escapeshellarg($path) . ' 2>&1', $out, $code); }
        else { exec('rm -f -- ' . escapeshellarg($path) . ' 2>&1', $out, $code); }
        cli_out($code===0?'Deleted: '.$path:implode("\n",$out)); exit($code);

    case 'cleanup_logs':
        exec('find /opt/youtube-live/logs -type f -mtime +2 -delete 2>&1; find /var/www/stream-panel/logs -type f -mtime +2 -delete 2>&1; journalctl --vacuum-time=2d 2>&1', $out, $code); cli_out(implode("\n", $out) ?: 'Logs cleaned'); exit(0);

    case 'cleanup_apt':
        exec('apt-get clean 2>&1', $out, $code); cli_out(implode("\n", $out) ?: 'APT cache cleaned'); exit($code);

    default:
        cli_out('Unknown action'); exit(1);
}
