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
$f = '/src/module/Wizard/view/wizard/wizard/users.phtml';
$users = [
  ['name'=>'bareos-mon','description'=>'Restricted console','profiles'=>[],'level'=>null,'managed'=>false],
  ['name'=>'joao','description'=>'<script>x</script>','profiles'=>['webui-readonly'],'level'=>'view','managed'=>true],
  ['name'=>'webadmin','description'=>null,'profiles'=>['webui-admin-wizard'],'level'=>'delete','managed'=>true],
];
foreach ([
  'lista' => ['me'=>'webadmin','users'=>$users,'error'=>null,'message'=>null,'post'=>[]],
  'erro + post' => ['me'=>'webadmin','users'=>$users,'error'=>'<b>x</b>','message'=>null,'post'=>['name'=>'"><i>','level'=>'create','description'=>'d']],
  'sucesso' => ['me'=>'webadmin','users'=>[],'error'=>null,'message'=>'User joao created.','post'=>[],'director_error'=>'d'],
] as $name => $v) {
  $html = (new R($v))->render($f);
  $c = [];
  if (preg_match('/<script>x|<b>x|"><i>/', $html)) $c[] = 'XSS!';
  if ($name === 'lista') {
    // webadmin = eu: sem botão excluir nem alterar nível; joao: tem os dois; bareos-mon: não gerenciado
    preg_match_all('/name="action" value="(level|delete)">\s*<input type="hidden" name="name" value="([^"]+)"/', $html, $m, PREG_SET_ORDER);
    $acts = array_map(function($x){return $x[1].':'.$x[2];}, $m);
    $c[] = 'ações=' . implode(',', $acts);
    if (strpos($html, 'Not managed here') === false) $c[] = 'bareos-mon deveria ser não gerenciado';
  }
  echo str_pad($name, 14), " OK (", strlen($html), " bytes) ", implode(' ', $c), "\n";
}
