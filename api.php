<?php
declare(strict_types=1);
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_login(); ensure_runtime_dirs();
$action = $_GET['action'] ?? $_POST['action'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') require_csrf();

function sudo_php_cli(array $args): array {
    $php = '/usr/bin/php';
    $cmd = array_merge(['sudo', $php, PANEL_ROOT . '/panel_cli.php'], $args);
    $escaped = array_map('escapeshellarg', $cmd);
    $out=[]; $code=0; exec(implode(' ', $escaped) . ' 2>&1', $out, $code);
    return ['code'=>$code, 'output'=>implode("\n", $out)];
}

switch ($action) {
    case 'metrics':
        $load = sys_getloadavg();
        $cpu = 0.0;
        $stat1 = @file('/proc/stat'); usleep(120000); $stat2 = @file('/proc/stat');
        if ($stat1 && $stat2) {
            $a = array_map('intval', array_slice(preg_split('/\s+/', trim($stat1[0])), 1));
            $b = array_map('intval', array_slice(preg_split('/\s+/', trim($stat2[0])), 1));
            $idleA = $a[3] + ($a[4] ?? 0); $idleB = $b[3] + ($b[4] ?? 0);
            $totalA = array_sum($a); $totalB = array_sum($b);
            $cpu = ($totalB-$totalA)>0 ? round((1 - (($idleB-$idleA)/($totalB-$totalA))) * 100, 1) : 0;
        }
        $memInfo = @file('/proc/meminfo') ?: [];
        $mem=[]; foreach($memInfo as $line){[$k,$v]=array_pad(explode(':',$line,2),2,''); $mem[$k]=(float)filter_var($v,FILTER_SANITIZE_NUMBER_FLOAT);}
        $totalKb=$mem['MemTotal']??1; $availKb=$mem['MemAvailable']??0; $usedKb=max(0,$totalKb-$availKb); $ram=round(($usedKb/$totalKb)*100,1);
        $disk=disk_overview();
        $net1=@file('/proc/net/dev')?:[]; usleep(1000000); $net2=@file('/proc/net/dev')?:[];
        $rx1=$tx1=$rx2=$tx2=0;
        foreach([$net1, $net2] as $idx=>$lines){foreach($lines as $line){if(!str_contains($line,':'))continue;[$iface,$data]=explode(':',$line,2);$iface=trim($iface);if($iface==='lo')continue;$p=preg_split('/\s+/',trim($data));if(count($p)<16)continue;if($idx===0){$rx1+=(int)$p[0];$tx1+=(int)$p[8];}else{$rx2+=(int)$p[0];$tx2+=(int)$p[8];}}}
        $ff=trim(shell_exec('pgrep -fc ffmpeg 2>/dev/null') ?? '0');
        $uptimeSeconds=(float)explode(' ', trim(@file_get_contents('/proc/uptime') ?: '0'))[0];
        json_response(['ok'=>true,'cpu'=>$cpu,'ram'=>$ram,'ram_sub'=>bytes_human($usedKb*1024).' / '.bytes_human($totalKb*1024),'disk'=>$disk['used_percent'],'disk_sub'=>$disk['used_human'].' / '.$disk['total_human'],'upload_bps'=>max(0,$tx2-$tx1),'download_bps'=>max(0,$rx2-$rx1),'ffmpeg'=>(int)$ff,'uptime_seconds'=>$uptimeSeconds]);

    case 'streams':
        $streams=[]; foreach(load_streams() as $s){$svc=$s['service_name']??service_name_for_stream($s['id']);$status=trim(shell_exec('systemctl is-active '.escapeshellarg($svc).' 2>/dev/null')??'unknown');$s['status']=$status;$s['stream_key_masked']=mask_stream_key($s['stream_key']??'');unset($s['stream_key']);$streams[]=$s;} json_response(['ok'=>true,'streams'=>$streams]);

    case 'create_stream':
        $name=trim($_POST['name']??''); $key=trim($_POST['stream_key']??''); $type=$_POST['type']??'video_loop';
        if($name===''||$key==='') json_response(['ok'=>false,'error'=>'Name and stream key are required'],422);
        $id=safe_id($name); $videoPath=trim($_POST['video_path']??'');
        if(!empty($_FILES['video_file']['tmp_name'])){ if(!is_dir(YOUTUBE_UPLOADS)) mkdir(YOUTUBE_UPLOADS,0775,true); $base=preg_replace('/[^a-zA-Z0-9._-]/','-',basename($_FILES['video_file']['name'])); $target=YOUTUBE_UPLOADS.'/'.$id.'-'.$base; if(!move_uploaded_file($_FILES['video_file']['tmp_name'],$target)) json_response(['ok'=>false,'error'=>'Upload failed'],500); $videoPath=$target; }
        $stream=['id'=>$id,'name'=>$name,'type'=>$type,'stream_key'=>$key,'service_name'=>service_name_for_stream($id),'created_at'=>date('c')];
        if($type==='website'){$stream['website_url']=trim($_POST['website_url']??'');$stream['width']=(int)($_POST['width']??1280);$stream['height']=(int)($_POST['height']??720);$stream['crop']=['x'=>(int)($_POST['crop_x']??0),'y'=>(int)($_POST['crop_y']??0),'w'=>(int)($_POST['crop_w']??$stream['width']),'h'=>(int)($_POST['crop_h']??$stream['height'])];$stream['overlay_text']=trim($_POST['overlay_text']??'');$stream['start_delay']=(int)($_POST['start_delay']??10); if($stream['website_url']==='') json_response(['ok'=>false,'error'=>'Website URL is required'],422);} else { if($videoPath==='') json_response(['ok'=>false,'error'=>'Video file/path is required'],422); $stream['video_path']=$videoPath; }
        $streams=load_streams(); $streams[]=$stream; save_streams($streams);
        $res=sudo_php_cli(['create_service', $id]); json_response(['ok'=>$res['code']===0,'message'=>$res['code']===0?'Stream created':'Stream saved, but service creation failed: '.$res['output'],'stream'=>$stream]);

    case 'start_stream': $id=$_POST['id']??''; $s=stream_by_id($id); if(!$s) json_response(['ok'=>false,'error'=>'Stream not found'],404); $r=run_cmd(['sudo','/usr/bin/systemctl','start',$s['service_name']]); json_response(['ok'=>$r['code']===0,'output'=>$r['output']]);
    case 'stop_stream': $id=$_POST['id']??''; $s=stream_by_id($id); if(!$s) json_response(['ok'=>false,'error'=>'Stream not found'],404); $r=run_cmd(['sudo','/usr/bin/systemctl','stop',$s['service_name']]); json_response(['ok'=>$r['code']===0,'output'=>$r['output']]);
    case 'logs': $out=trim(shell_exec('tail -n 300 '.escapeshellarg(LOG_DIR.'/panel.log').' 2>/dev/null; echo; journalctl -u "stream-panel-*" -n 80 --no-pager 2>/dev/null')??''); json_response(['ok'=>true,'logs'=>$out?:'No logs yet']);
    case 'cleanup_logs': $r=sudo_php_cli(['cleanup_logs']); json_response(['ok'=>$r['code']===0,'output'=>$r['output']]);

    case 'storage_overview': json_response(['ok'=>true,'overview'=>disk_overview()]);
    case 'storage_status': json_response(['ok'=>true,'status'=>read_json_file(STORAGE_STATUS_FILE,['state'=>'idle']),'result'=>read_json_file(STORAGE_RESULT_FILE,[]),'large_files'=>read_json_file(STORAGE_LARGE_FILES_FILE,[]),'overview'=>disk_overview()]);
    case 'start_storage_scan': $path=$_POST['path']??'/'; $cmd='sudo /usr/bin/php '.escapeshellarg(PANEL_ROOT.'/panel_cli.php').' storage_scan '.escapeshellarg(base64_encode($path)).' >> '.escapeshellarg(LOG_DIR.'/storage-scan.log').' 2>&1 & echo $!'; $out=[]; $code=0; exec($cmd,$out,$code); json_response(['ok'=>$code===0,'output'=>implode('\n',$out)]);
    case 'stop_storage_scan': $r=sudo_php_cli(['stop_storage_scan']); json_response(['ok'=>$r['code']===0,'output'=>$r['output']]);
    case 'delete_path': $path=$_POST['path']??''; $confirm=$_POST['confirm']??''; if($confirm!=='DELETE') json_response(['ok'=>false,'error'=>'Type DELETE to confirm'],422); $r=sudo_php_cli(['delete_path', base64_encode($path)]); json_response(['ok'=>$r['code']===0,'output'=>$r['output']]);
    case 'cleanup_apt': $r=sudo_php_cli(['cleanup_apt']); json_response(['ok'=>$r['code']===0,'output'=>$r['output']]);
    default: json_response(['ok'=>false,'error'=>'Unknown action'],404);
}
