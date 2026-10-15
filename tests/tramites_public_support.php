<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
class TramitesPublicTestPDO extends PDO
{
    public int $prepared = 0;
    public bool $fail = false;
    public function __construct()
    {
        parent::__construct('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $this->exec('CREATE TABLE tramites (id INTEGER PRIMARY KEY,titulo TEXT,resumen TEXT,descripcion TEXT,requisitos TEXT,procedimiento TEXT,oficina_responsable TEXT,horario_atencion TEXT,costo TEXT,plazo TEXT,visible INTEGER,orden INTEGER)');
        $this->exec('CREATE TABLE archivos (id INTEGER PRIMARY KEY,tamano_bytes INTEGER)');
        $this->exec('CREATE TABLE documentos (id INTEGER PRIMARY KEY,archivo_id INTEGER,titulo TEXT,descripcion TEXT,categoria TEXT,visible INTEGER,orden INTEGER)');
        $this->exec("INSERT INTO documentos VALUES (1,NULL,'Documento aislado','Descripción sintética','Gestiones',1,0)");
        $s=$this->prepare('INSERT INTO tramites (id,titulo,resumen,descripcion,requisitos,procedimiento,oficina_responsable,horario_atencion,costo,plazo,visible,orden) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
        for($i=1;$i<=20;$i++)$s->execute([$i,'Grupo trámite '.$i,$i===1?null:'Resumen Grupo '.$i,'Descripción alternativa <b>segura</b>.',$i===1?"Documento A\nDocumento B":null,$i===1?"Paso uno\nPaso dos":null,null,null,null,null,1,$i%3]);
        $s->execute([21,'Porcentaje 100%',null,'Solo descripción',null,null,null,null,null,null,1,0]);
        $s->execute([22,'Guion_bajo',null,'Solo descripción',null,null,null,null,null,null,1,0]);
        $s->execute([23,'Signo!',null,'Solo descripción',null,null,null,null,null,null,1,0]);
        $s->execute([24,"Comilla ' OR 1=1 --",'Coincidencia resumen','TOKEN_SOLO_DESCRIPCION',null,null,null,null,null,null,1,0]);
        $s->execute([25,'<script>alert(1)</script>',null,'Texto <img src=x onerror=alert(1)> seguro.',"<script>malicioso</script>\nSegundo requisito",null,null,null,null,null,1,0]);
        $s->execute([99,'OCULTO_NO_PUBLICAR','Reservado','No divulgar',null,null,null,null,null,null,0,-1]);
        $this->prepared=0;
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->prepared++;
        if($this->fail && str_contains($query,'tramites'))throw new PDOException('SECRET SQL /private/file');
        return parent::prepare($query,$options);
    }
}
