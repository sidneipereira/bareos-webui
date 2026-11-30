<?php
// Renders the "New backup" form (with the database step) without a webui.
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
$f = '/src/module/Wizard/view/wizard/wizard/index.phtml';
$lists = ['clients'=>['db01-fd'],'filesets'=>['LinuxAll'],'schedules'=>['WeeklyCycle'],'pools'=>['Full'],
          'storages'=>['File'],'messages'=>['Standard'],'jobdefs'=>['DefaultJob'],'jobs'=>[]];
foreach ([
  'vazio' => [],
  'banco pg' => ['fs_mode'=>'database','db_engine'=>'postgresql','db_fs_name'=>'"><x','db_names'=>"</textarea><x>\nloja",
                 'db_dir'=>'/srv/"><x','db_user'=>'postgres','db_port'=>'5433','db_cleanup'=>'1'],
  'banco mysql' => ['fs_mode'=>'database','db_engine'=>'mysql','db_defaults'=>'/root/.my.cnf'],
] as $name => $post) {
  $_SESSION['bareos']['commands']['delete']['permission'] = true;
  $html = (new R(['lists'=>$lists,'storage_labels'=>[],'post'=>$post,'error'=>null]))->render($f);
  $c = [];
  if (preg_match('/"><x|<x>/', $html)) $c[] = 'XSS!';
  $c[] = 'radio banco=' . substr_count($html, 'name="fs_mode" value="database"');
  if (preg_match('/value="database" checked/', $html)) $c[] = 'banco marcado';
  if (preg_match('/value="postgresql" selected/', $html)) $c[] = 'pg selecionado';
  if (preg_match('/name="db_cleanup" value="1" checked/', $html)) $c[] = 'limpeza marcada';
  foreach (['fs-db', 'db-pg-wrap', 'db-mysql-wrap', 'db_fs_name', 'db_dir', 'db_names'] as $id) {
    if (strpos($html, "id=\"$id\"") === false) $c[] = "FALTA $id";
  }
  echo str_pad($name, 12), " OK (", strlen($html), " bytes) ", implode(' ', $c), "\n";
}
