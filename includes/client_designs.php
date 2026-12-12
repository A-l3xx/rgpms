<?php
require_once __DIR__.'/project_templates.php';
function design_photo_url(string $name): string {return BASE_URL.'/uploads/client_designs/'.rawurlencode($name);}
function design_uploads(int $templateId, array $files): ?string {
 if (empty($files['name']) || !is_array($files['name'])) return null;
 $count=count($files['name']); if($count>8)return 'Upload at most eight photos at once.';
 $existing=db()->prepare('SELECT COUNT(*) FROM client_template_images WHERE template_id=?');$existing->execute([$templateId]);
 if((int)$existing->fetchColumn()+$count>16)return 'Each design supports up to 16 images.';
 $dir=__DIR__.'/../uploads/client_designs';if(!is_dir($dir)&&!mkdir($dir,0755,true))return 'Photo storage unavailable.';
 $mimeTool=new finfo(FILEINFO_MIME_TYPE);$prepared=[];
 for($i=0;$i<$count;$i++){
  if(($files['error'][$i]??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)continue;
  if(($files['error'][$i]??0)!==UPLOAD_ERR_OK||($files['size'][$i]??0)>5*1024*1024)return 'Photos must be JPG, PNG or WEBP, 5 MB maximum each.';
  $tmp=$files['tmp_name'][$i];$mime=$mimeTool->file($tmp);$ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]??null;
  if(!$ext||!getimagesize($tmp))return 'Only valid JPG, PNG and WEBP images are accepted.';
  $prepared[]=[$tmp,bin2hex(random_bytes(16)).'.'.$ext];
 }
 foreach($prepared as [$tmp,$name]){
  if(!move_uploaded_file($tmp,$dir.'/'.$name))return 'Could not save uploaded photos.';
  db()->prepare('INSERT INTO client_template_images(template_id,stored_name) VALUES(?,?)')->execute([$templateId,$name]);
 }
 return null;
}
function design_images(int $id):array{$s=db()->prepare('SELECT * FROM client_template_images WHERE template_id=? ORDER BY id DESC');$s->execute([$id]);return $s->fetchAll();}
function design_get(int $id,?int $owner=null):?array{$sql='SELECT t.*,u.full_name AS owner_name,u.email AS owner_email FROM client_design_templates t JOIN users u ON u.id=t.owner_user_id WHERE t.id=?';$args=[$id];if($owner!==null){$sql.=' AND t.owner_user_id=?';$args[]=$owner;}$s=db()->prepare($sql);$s->execute($args);return $s->fetch()?:null;}
function design_remove_image(int $imageId,int $templateId):void{$s=db()->prepare('SELECT stored_name FROM client_template_images WHERE id=? AND template_id=?');$s->execute([$imageId,$templateId]);$name=$s->fetchColumn();if(!$name)return;db()->prepare('DELETE FROM client_template_images WHERE id=? AND template_id=?')->execute([$imageId,$templateId]);@unlink(__DIR__.'/../uploads/client_designs/'.$name);}


/** Ensure the optional guided brief table is present on local installs. */
function design_briefs_setup(): void {
 static $ready=false;
 if ($ready) return;
 db()->exec("CREATE TABLE IF NOT EXISTS client_design_briefs (template_id INT UNSIGNED NOT NULL PRIMARY KEY, details_json LONGTEXT NOT NULL, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, CONSTRAINT fk_client_design_brief FOREIGN KEY (template_id) REFERENCES client_design_templates(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $ready=true;
}
/** Track design-review assignments without converting client ideas into live projects. */
function design_review_setup(): void {
 static $ready=false;
 if ($ready) return;
 design_briefs_setup();
 db()->exec("CREATE TABLE IF NOT EXISTS client_design_reviews (template_id INT UNSIGNED NOT NULL PRIMARY KEY, reviewer_user_id INT UNSIGNED NULL, assigned_by INT UNSIGNED NULL, assigned_at DATETIME NULL, reviewed_at DATETIME NULL, CONSTRAINT fk_design_review_template FOREIGN KEY (template_id) REFERENCES client_design_templates(id) ON DELETE CASCADE, CONSTRAINT fk_design_review_reviewer FOREIGN KEY (reviewer_user_id) REFERENCES users(id) ON DELETE SET NULL, CONSTRAINT fk_design_review_assigner FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE SET NULL, INDEX idx_design_reviewer (reviewer_user_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 design_internal_feedback_setup();
 $ready=true;
}
function design_review_info(int $id): ?array {
 $stmt=db()->prepare('SELECT r.*,u.full_name AS reviewer_name FROM client_design_reviews r LEFT JOIN users u ON u.id=r.reviewer_user_id WHERE r.template_id=?');
 $stmt->execute([$id]);return $stmt->fetch()?:null;
}

/** Private notes from assigned personnel: never copied into client-facing feedback. */
function design_internal_feedback_setup(): void {
 static $ready=false;
 if($ready)return;
 db()->exec("CREATE TABLE IF NOT EXISTS client_design_personnel_feedback (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  template_id INT UNSIGNED NOT NULL,
  personnel_user_id INT UNSIGNED NOT NULL,
  comment TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_internal_template (template_id,created_at),
  CONSTRAINT fk_internal_template FOREIGN KEY (template_id) REFERENCES client_design_templates(id) ON DELETE CASCADE,
  CONSTRAINT fk_internal_personnel FOREIGN KEY (personnel_user_id) REFERENCES users(id) ON DELETE CASCADE
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $ready=true;
}
function design_internal_feedback(int $templateId): array {
 design_internal_feedback_setup();
 $q=db()->prepare('SELECT f.*,u.full_name AS personnel_name FROM client_design_personnel_feedback f JOIN users u ON u.id=f.personnel_user_id WHERE f.template_id=? ORDER BY f.id DESC');
 $q->execute([$templateId]);return $q->fetchAll();
}
function design_submit_internal_feedback(int $templateId,int $personnelId,string $comment):void {
 design_internal_feedback_setup();
 $comment=trim($comment);
 if(mb_strlen($comment)<5||mb_strlen($comment)>5000)throw new InvalidArgumentException('Enter an internal review comment between 5 and 5000 characters.');
 $q=db()->prepare("SELECT t.title,r.assigned_by FROM client_design_reviews r JOIN client_design_templates t ON t.id=r.template_id JOIN users u ON u.id=r.reviewer_user_id JOIN roles role ON role.id=u.role_id WHERE r.template_id=? AND r.reviewer_user_id=? AND role.name='personnel'");
 $q->execute([$templateId,$personnelId]);$design=$q->fetch();
 if(!$design)throw new InvalidArgumentException('You are not assigned to this design.');
 $pdo=db();$pdo->beginTransaction();
 try {
  $pdo->prepare('INSERT INTO client_design_personnel_feedback(template_id,personnel_user_id,comment) VALUES(?,?,?)')->execute([$templateId,$personnelId,$comment]);
  // Notify admins only. No client notification or client-facing status change.
  $admins=$pdo->query("SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.name='admin' AND u.is_active=1")->fetchAll(PDO::FETCH_COLUMN);
  foreach(array_unique(array_map('intval',$admins)) as $adminId){
   notify($adminId,'Personnel design review received','Internal feedback submitted for: '.$design['title'],'admin/client_designs.php?id='.$templateId);
  }
  $pdo->prepare('UPDATE client_design_reviews SET reviewed_at=NOW() WHERE template_id=? AND reviewer_user_id=?')->execute([$templateId,$personnelId]);
  $pdo->commit();
 }catch(Throwable $e){$pdo->rollBack();throw $e;}
}

/** Link one approved client design to one live project. Install SQL migration first. */
function design_linked_project(int $templateId): ?int {
 $q=db()->prepare('SELECT project_id FROM client_design_project_links WHERE template_id=?');
 $q->execute([$templateId]);
 $result=$q->fetchColumn();
 return $result===false?null:(int)$result;
}

/** Must run within the review transaction after locking the design row. */
function design_create_project_from_approval(PDO $pdo,array $design,int $approverId): int {
 $id=(int)$design['id'];
 $q=$pdo->prepare('SELECT project_id FROM client_design_project_links WHERE template_id=?');
 $q->execute([$id]);
 if(($existing=$q->fetchColumn())!==false)return (int)$existing;

 // Clients registered through the public portal may have a login but not a clients record.
 $clientQuery=$pdo->prepare('SELECT id FROM clients WHERE user_id=? ORDER BY id ASC LIMIT 1 FOR UPDATE');
 $clientQuery->execute([(int)$design['owner_user_id']]);
 $clientId=$clientQuery->fetchColumn();
 if($clientId===false){
  $owner=$pdo->prepare('SELECT full_name,email,phone FROM users WHERE id=?');
  $owner->execute([(int)$design['owner_user_id']]);
  $user=$owner->fetch(PDO::FETCH_ASSOC);
  if(!$user)throw new RuntimeException('The client account no longer exists.');
  $pdo->prepare('INSERT INTO clients (user_id,company_name,contact_person,email,phone) VALUES (?,?,?,?,?)')
   ->execute([(int)$design['owner_user_id'],$user['full_name'],$user['full_name'],$user['email'],$user['phone']??null]);
  $clientId=(int)$pdo->lastInsertId();
 }

 $brief=$pdo->prepare('SELECT details_json FROM client_design_briefs WHERE template_id=?');
 $brief->execute([$id]);
 $details=json_decode((string)($brief->fetchColumn()?:'{}'),true);
 if(!is_array($details))$details=[];
 $description="Approved client design #".$id."\n\n".(string)$design['description'];
 if(trim((string)$design['changes_requested'])!=='')$description.="\n\nRequested changes:\n".$design['changes_requested'];
 foreach($details as $key=>$value){
  if(!is_scalar($value)||trim((string)$value)==='')continue;
  $description.="\n".ucwords(str_replace('_',' ',(string)$key)).': '.(string)$value;
 }
 $description.="\n\nSource design and uploaded inspiration images remain in the client design workspace.";

 // A range or estimate is not an agreed contract budget.
 $budget=trim((string)($design['budget']??''));
 $budgetNumber=preg_match('/^[0-9]+(?:\.[0-9]{1,2})?$/',$budget)?(float)$budget:0;
 $area=$details['floor_area']??null;
 $areaNumber=is_scalar($area)&&preg_match('/^[0-9]+(?:\.[0-9]+)?$/',trim((string)$area))?(float)$area:null;
 $start=$details['start_date']??'';
 $startDate=is_string($start)&&preg_match('/^\d{4}-\d{2}-\d{2}$/',$start)?$start:null;

 $pdo->prepare("INSERT INTO projects (client_id,project_manager_id,name,build_type,square_meters,location,start_date,status,progress_percent,budget,description) VALUES (?,?,?,?,?,?,?,'not_yet_commenced',0,?,?)")
  ->execute([(int)$clientId,$approverId,$design['title'],$design['category']?:null,$areaNumber,$design['location']?:null,$startDate,$budgetNumber,$description]);
 $projectId=(int)$pdo->lastInsertId();
 $pdo->prepare('INSERT INTO client_design_project_links(template_id,project_id,approved_by) VALUES (?,?,?)')
  ->execute([$id,$projectId,$approverId]);
 return $projectId;
}

/** Design-review decisions and client-visible audit trail. */
function design_review_history(int $templateId): array {
 $q=db()->prepare("SELECT h.*, u.full_name AS reviewer_name FROM client_design_feedback_history h JOIN users u ON u.id=h.reviewer_user_id JOIN roles r ON r.id=u.role_id WHERE h.template_id=? AND r.name='admin' ORDER BY h.id DESC");
 $q->execute([$templateId]); return $q->fetchAll();
}
function design_publish_review(int $templateId,int $reviewerId,string $status,string $note):void {
 if(!in_array($status,['reviewing','approved','declined','revision_requested'],true))throw new InvalidArgumentException('Invalid review outcome');
 if(in_array($status,['declined','revision_requested'],true)&&mb_strlen(trim($note))<10)throw new InvalidArgumentException('Provide a reason of at least 10 characters for declining or requesting changes.');
 if(mb_strlen($note)>5000)throw new InvalidArgumentException('Feedback is too long.');
 $auth=db()->prepare("SELECT 1 FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND r.name='admin' AND u.is_active=1");$auth->execute([$reviewerId]);
 if(!$auth->fetchColumn())throw new InvalidArgumentException('Only an administrator can publish a client-visible decision.');
 $labels=['reviewing'=>'Your design is being reviewed','approved'=>'Your design has been approved','declined'=>'Your design was declined','revision_requested'=>'Changes requested for your design'];
 $pdo=db();$pdo->beginTransaction();
 try {
  $lock=$pdo->prepare('SELECT * FROM client_design_templates WHERE id=? FOR UPDATE');
  $lock->execute([$templateId]);
  $t=$lock->fetch(PDO::FETCH_ASSOC);
  if(!$t)throw new InvalidArgumentException('Design does not exist.');
  // A converted design can never be put back into revision/rejected state.
  $linked=design_linked_project($templateId);
  if($linked!==null && $status!=='approved')throw new InvalidArgumentException('This design is already linked to a project. Update the project instead.');
  if(!in_array($t['status'],['submitted','reviewing','approved'],true) && $linked===null)
   throw new InvalidArgumentException('The client must submit the design before approval.');
  $projectId=null;
  if($status==='approved')$projectId=design_create_project_from_approval($pdo,$t,$reviewerId);
  $pdo->prepare('UPDATE client_design_templates SET status=?,admin_note=? WHERE id=?')->execute([$status,$note,$templateId]);
  $pdo->prepare('INSERT INTO client_design_feedback_history (template_id,reviewer_user_id,decision,feedback) VALUES (?,?,?,?)')->execute([$templateId,$reviewerId,$status,$note]);
  $message='Design: '.$t['title'].($note?' — '.$note:'');
  if($projectId!==null)$message.=' Your project has been created and is awaiting planning.';
  notify((int)$t['owner_user_id'],$labels[$status],$message,$projectId!==null?'client/project_view.php?id='.$projectId:'client/designs.php?id='.$templateId);
  $pdo->commit();
 }catch(Throwable $e){$pdo->rollBack();throw $e;}
}
