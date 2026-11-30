<?php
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
$D='/src/module/Wizard/view/wizard/wizard/';
$cfg = ['job_file'=>'/etc/bareos/bareos-dir.d/job/teste-wizard.conf','jobdefs'=>'DefaultJob',
  'fileset'=>['name'=>'teste-wizard-fs','file'=>'/x','used_by'=>[],'removable'=>true],
  'schedule'=>['name'=>null,'file'=>null,'used_by'=>[],'removable'=>false]];
$plan = ['jobs'=>[['jobid'=>'3','jobbytes'=>'1377982','jobstatus'=>'T']],'bytes'=>1377982,'running'=>[],
  'volumes'=>['Incremental-0001'=>['name'=>'Incremental-0001','status'=>'Append','bytes'=>1846338,'storage'=>'File','pool'=>'','others'=>['BackupCatalog'],'exclusive'=>false],
              'Teste-0009'=>['name'=>'Teste-0009','status'=>'Full','bytes'=>5368709120,'storage'=>'File','pool'=>'','others'=>[],'exclusive'=>true]]];
$base = ['jobs'=>['backup-bareos-fd','teste-wizard'],'job'=>'teste-wizard','error'=>null,'post'=>[],'config'=>$cfg,'config_error'=>null,'plan'=>$plan,'data_acl_missing'=>null];
$cases = [
 'lista vazia' => ['delete.phtml', ['jobs'=>['a'],'job'=>null,'error'=>null,'post'=>[],'plan'=>null,'config'=>null,'config_error'=>null,'data_acl_missing'=>null]],
 'plano completo' => ['delete.phtml', $base],
 'sem ACL' => ['delete.phtml', ['data_acl_missing'=>'delete, purge'] + $base],
 'rodando + erro' => ['delete.phtml', ['plan'=>['running'=>['7']] + $plan, 'error'=>'Digite <b>', 'post'=>['mode'=>'data','remove_fileset'=>'1']] + $base],
 'config não removível' => ['delete.phtml', ['config'=>null,'config_error'=>'The job "duplo" is not defined...'] + $base],
 'sem execuções' => ['delete.phtml', ['plan'=>['jobs'=>[],'bytes'=>0,'running'=>[],'volumes'=>[]]] + $base],
 'resultado dados' => ['delete-done.phtml', ['result_mode'=>'data','job'=>'teste-wizard','log'=>[['cmd'=>'delete jobid=3 yes','out'=>'Jobid 3 deleted']],'volume_files'=>['Teste-0009'=>'removed','X'=>'weird'],'config_files'=>['/etc/a.conf'],'reload'=>'reloaded']],
 'resultado com erros' => ['delete-done.phtml', ['result_mode'=>'config','job'=>'j','log'=>[],'volume_files'=>[],'config_files'=>[],'config_error'=>'falhou <x>','director_error'=>'d']],
];
foreach ($cases as $name => [$f, $v]) {
  $html = (new R($v))->render($D.$f);
  $checks = [];
  if (strpos($html, '<b>') !== false || strpos($html, '<x>') !== false) $checks[] = 'XSS!';
  if ($name === 'sem ACL' && !preg_match('/value="data" disabled/', $html)) $checks[] = 'radio data deveria estar desabilitado';
  if ($name === 'rodando + erro' && !preg_match('/btn-danger" disabled/', $html)) $checks[] = 'botão deveria estar desabilitado';
  if ($name === 'plano completo' && strpos($html, 'Teste-0009 (5,00 GB freed)') === false) $checks[] = 'texto de espaço liberado';
  echo str_pad($name, 22), " OK (", strlen($html), " bytes) ", implode(' ', $checks), "\n";
}
