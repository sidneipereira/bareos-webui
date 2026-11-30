<?php
session_start();
class R {
  public $v; function __construct($v){$this->v=$v;}
  function __get($k){ return $this->v[$k] ?? null; }
  function __isset($k){ return isset($this->v[$k]); }
  function escapeHtml($s){ return htmlspecialchars((string)$s, ENT_QUOTES); }
  function escapeHtmlAttr($s){ return htmlspecialchars((string)$s, ENT_QUOTES); }
  function url($r,$p=[]){ return "/bareos-webui/$r/".($p['action']??''); }
  function headTitle($t){ return ''; }
  function translate($s,$d=null){ if($d!=='wizard') throw new Exception('sem dominio: '.$s); return $s; }
  function render($f){ ob_start(); include $f; return ob_get_clean(); }
}
error_reporting(E_ALL); set_error_handler(function($n,$s,$f,$l){ throw new ErrorException($s,0,$n,$f,$l); });
$f = '/src/module/Wizard/view/wizard/wizard/storage.phtml';
$nfs = ['target'=>'/backup/bareos','source'=>'nas.example.com:/export/backup','fstype'=>'nfs4'];
$storages = [
  ['name'=>'File','device'=>'FileStorage','media_type'=>'File','path'=>'/backup/bareos','description'=>'File device <b>x</b>','used_by'=>['jobdefs DefaultJob'],'managed'=>true,'exists'=>true,'writable'=>true,'mount'=>$nfs,'total'=>24189255811072,'free'=>11126135808000],
  ['name'=>'financeiro','device'=>'financeiro','media_type'=>'File-financeiro','path'=>'/backup/bareos/financeiro','description'=>null,'used_by'=>[],'managed'=>true,'exists'=>false,'writable'=>false,'mount'=>$nfs,'total'=>null,'free'=>null],
  ['name'=>'Tape','device'=>'LTO','media_type'=>'LTO-8','path'=>null,'description'=>null,'used_by'=>[],'managed'=>false],
];
$stats = ['File'=>['count'=>2,'bytes'=>19943604651]];
foreach ([
  'admin' => ['storages'=>$storages,'stats'=>$stats,'can_manage'=>true,'error'=>null,'message'=>'Location x created in /y.','post'=>[],'restart'=>['ok'=>true,'output'=>'ok']],
  'visualizador' => ['storages'=>$storages,'stats'=>$stats,'can_manage'=>false,'error'=>null,'message'=>null,'post'=>[],'restart'=>null],
  'erro restart' => ['storages'=>$storages,'stats'=>[],'can_manage'=>true,'error'=>"falhou <i>\nsaida",'message'=>null,'post'=>['name'=>'"><x','path'=>'/a','create_dir'=>'1'],'restart'=>['ok'=>false,'output'=>'x']],
] as $name => $v) {
  $_SESSION['bareos']['commands']['delete']['permission'] = $v['can_manage'];
  $html = (new R($v))->render($f);
  $c = [];
  if (preg_match('/<b>x|<i>|"><x/', $html)) $c[] = 'XSS!';
  $c[] = 'botões remover=' . substr_count($html, 'name="action" value="delete"');
  $c[] = 'form criar=' . substr_count($html, 'name="action" value="create"');
  if (preg_match('/width:(\d+)%/', $html, $m)) $c[] = "uso NFS={$m[1]}%";
  echo str_pad($name, 14), " OK (", strlen($html), " bytes) ", implode(' ', $c), "\n";
}
