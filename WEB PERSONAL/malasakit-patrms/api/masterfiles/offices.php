<?php
require __DIR__ . '/../../includes/bootstrap.php';
$me = require_role(['System Administrator']);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $q = trim((string)($_GET['q'] ?? '')); $status = in_array((string)($_GET['status'] ?? 'all'), ['active', 'inactive', 'all'], true) ? (string)($_GET['status'] ?? 'all') : 'all';
    $page = max(1, (int)($_GET['page'] ?? 1)); $per = 10; $where=[]; $params=[];
    if ($q !== '') { $like='%' . addcslashes($q,'%_\\') . '%'; $where[]='(office_code LIKE ? OR office_name LIKE ?)'; array_push($params,$like,$like); }
    if ($status === 'active') $where[]='is_active = 1'; if ($status === 'inactive') $where[]='is_active = 0';
    $w=$where?'WHERE '.implode(' AND ', $where):''; $total=(int)db_value("SELECT COUNT(*) FROM mf_offices $w",$params); $offset=($page-1)*$per;
    $rows=db_all("SELECT office_id,office_code,office_name,office_type,is_active FROM mf_offices $w ORDER BY office_name LIMIT $per OFFSET $offset",$params);
    json_ok(['offices'=>array_map(fn($r)=>['id'=>(int)$r['office_id'],'office_code'=>$r['office_code'],'office_name'=>$r['office_name'],'office_type'=>$r['office_type'],'is_active'=>(bool)$r['is_active']],$rows),'total'=>$total,'page'=>$page,'per_page'=>$per]);
}

require_method('POST'); csrf_verify();
$in=json_input(); $action=(string)($in['action']??'save'); $id=(int)($in['id']??0);
if ($action==='toggle') {
    $office=db_one('SELECT office_id,is_active FROM mf_offices WHERE office_id=?',[$id]); if(!$office) json_error(404,'Office not found.');
    if ($office['is_active'] && db_value('SELECT 1 FROM mf_users WHERE office_id=? LIMIT 1',[$id])) json_error(409,'An office assigned to existing accounts cannot be deactivated.');
    $new=$office['is_active']?0:1; db_all('UPDATE mf_offices SET is_active=? WHERE office_id=?',[$new,$id]); audit($new?'ACTIVATE':'DEACTIVATE','mf_offices',$id);
    json_ok(['is_active'=>(bool)$new,'message'=>$new?'Office activated.':'Office deactivated.']);
}
if ($action!=='save') json_error(400,'Unknown action.');
$code=strtoupper(trim((string)($in['office_code']??''))); $name=trim((string)($in['office_name']??'')); $type=trim((string)($in['office_type']??'')); $errors=[];
if($code==='')$errors['office_code']='Office code is required.';
elseif(mb_strlen($code)>20)$errors['office_code']='Use no more than 20 characters.';
elseif(!preg_match('/^[A-Z0-9._-]+$/',$code))$errors['office_code']='Use letters, numbers, dots, dashes or underscores.';
elseif(db_value('SELECT 1 FROM mf_offices WHERE office_code=? AND office_id<>?',[$code,$id]))$errors['office_code']='That office code already exists.';
if($name==='')$errors['office_name']='Office name is required.';
elseif(mb_strlen($name)>150)$errors['office_name']='Use no more than 150 characters.';
elseif(db_value('SELECT 1 FROM mf_offices WHERE office_name=? AND office_id<>?',[$name,$id]))$errors['office_name']='That office name already exists.';
if(!in_array($type,['Internal','External'],true))$errors['office_type']='Choose an office type.';
if($errors)json_error(422,'Please correct the highlighted fields.',['errors'=>$errors]);
try{
    if($id){if(!db_value('SELECT 1 FROM mf_offices WHERE office_id=?',[$id]))json_error(404,'Office not found.');db_all('UPDATE mf_offices SET office_code=?,office_name=?,office_type=? WHERE office_id=?',[$code,$name,$type,$id]);audit('UPDATE','mf_offices',$id);json_ok(['id'=>$id,'message'=>'Office updated.']);}
    db_all('INSERT INTO mf_offices (office_code,office_name,office_type) VALUES (?,?,?)',[$code,$name,$type]);$newId=(int)db()->lastInsertId();audit('CREATE','mf_offices',$newId);json_ok(['id'=>$newId,'message'=>'Office created.'],201);
}catch(PDOException $e){if($e->getCode()==='23000')json_error(422,'Please correct the highlighted fields.',['errors'=>['office_code'=>'That office code or name already exists.']]);throw $e;}