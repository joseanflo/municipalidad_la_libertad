<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/tramites_public_support.php';
require dirname(__DIR__).'/includes/tramites_public.php';
$count=0;
function verify_tramite_public(bool $ok,string $label):void {global $count;if(!$ok)throw new RuntimeException($label);$count++;echo 'OK: '.$label.PHP_EOL;}
$p=new TramitesPublicTestPDO();
$f=tramites_publicos_filtros([]);$c=tramites_publicos_catalogo($p,$f);
verify_tramite_public($c['total']===25 && $c['paginas']===3 && count($c['items'])===9,'solo visibles y nueve por página');
verify_tramite_public(array_column($c['items'],'id')===[25,24,23,22,21,18,15,12,9],'orden ASC id DESC estable');
verify_tramite_public($p->prepared===2,'dos consultas sin N+1');
$c=tramites_publicos_catalogo($p,tramites_publicos_filtros(['tramite_pagina'=>'2']));verify_tramite_public(count($c['items'])===9 && $c['pagina']===2,'segunda página');
$c=tramites_publicos_catalogo($p,tramites_publicos_filtros(['tramite_pagina'=>'999']));verify_tramite_public(count($c['items'])===7 && $c['pagina']===3,'última página acotada');
foreach(['%'=>21,'_'=>22,'!'=>23,"'"=>24,'Coincidencia'=>24] as $q=>$expected) {
 $r=tramites_publicos_catalogo($p,tramites_publicos_filtros(['tramite_q'=>$q]));verify_tramite_public($r['total']===1 && (int)$r['items'][0]['id']===$expected,'búsqueda literal '.$q);
}
verify_tramite_public(tramites_publicos_catalogo($p,tramites_publicos_filtros(['tramite_q'=>'TOKEN_SOLO_DESCRIPCION']))['total']===0,'búsqueda únicamente título/resumen');
verify_tramite_public(tramites_publicos_catalogo($p,tramites_publicos_filtros(['tramite_q'=>"' OR 2=2 --"]))['total']===0,'inyección tratada como texto');
foreach([[],"\xff","bad\nvalue",str_repeat('a',201)] as $bad)verify_tramite_public(tramites_publicos_filtros(['tramite_q'=>$bad])['q']==='','texto GET inválido');
foreach([[], '-1','0','1.5','999999999999999999999'] as $bad)verify_tramite_public(tramites_publicos_filtros(['tramite_pagina'=>$bad])['pagina']===1,'página inválida');
verify_tramite_public(tramites_publicos_filtros(['tramite_q'=>str_repeat('á',200)])['q']===str_repeat('á',200),'límite UTF8');
verify_tramite_public(tramites_publicos_filtros(['q'=>'Documento','categoria'=>'Gestiones','pagina'=>'2'])===['q'=>'','pagina'=>1],'parámetros de Documentos independientes');
foreach([null,[],0,'0','-1','01','1.0','1 OR 1=1','../../config/database.php','99999999999999999999999'] as $bad)verify_tramite_public(tramites_publicos_id($bad)===null,'ID inválido rechazado');
verify_tramite_public(tramites_publicos_id('1')===1,'ID válido');
verify_tramite_public(tramites_publicos_obtener($p,99)===null && tramites_publicos_obtener($p,999)===null,'ocultos e inexistentes inaccesibles');
verify_tramite_public(tramites_publicos_obtener($p,1)['titulo']==='Grupo trámite 1','detalle visible');
verify_tramite_public(tramites_publicos_extracto(null,'<p>Texto <b>seguro</b>.</p>')==='Texto seguro.','extracto sin HTML');
verify_tramite_public(tramites_publicos_extracto('Resumen oficial','Otro texto')==='Resumen oficial','prioridad resumen');
verify_tramite_public(tramites_publicos_extracto(" \t ",'Descripción alternativa')==='Descripción alternativa','resumen solo espacios usa descripción');
verify_tramite_public(str_ends_with(tramites_publicos_extracto('',str_repeat('Texto ',100)),'…'),'extracto acotado');
verify_tramite_public(str_contains(nl2br(tramites_publicos_escapar("<script>x</script>\nPaso dos"),false),'&lt;script&gt;x&lt;/script&gt;<br>'),'escape antes de conservar saltos');
$url=tramites_publicos_url(['q'=>'100% & trámite'],2,['q'=>'Documento','categoria'=>'Gestiones','pagina'=>3,'redirect'=>'https://evil.invalid']);
parse_str(parse_url($url,PHP_URL_QUERY),$params);
verify_tramite_public($params===['q'=>'Documento','categoria'=>'Gestiones','pagina'=>'3','tramite_q'=>'100% & trámite','tramite_pagina'=>'2'] && str_ends_with($url,'#tramites'),'URL conserva búsqueda y estado independiente sin destino externo');
$p->exec('DELETE FROM tramites');verify_tramite_public(tramites_publicos_catalogo($p,tramites_publicos_filtros([]))['items']===[],'catálogo vacío');
echo "TOTAL: $count comprobaciones\n";
