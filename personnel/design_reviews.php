<?php
require_once __DIR__.'/../includes/layout.php';
require_once __DIR__.'/../includes/client_designs.php';
require_role('personnel');design_review_setup();
$uid=(int)current_user()['id'];$error='';$id=max(0,(int)($_GET['id']??$_POST['id']??0));
$stmt=db()->prepare('SELECT t.*,u.full_name AS owner_name,u.email AS owner_email FROM client_design_reviews r JOIN client_design_templates t ON t.id=r.template_id JOIN users u ON u.id=t.owner_user_id WHERE r.reviewer_user_id=? AND t.id=?');
$stmt->execute([$uid,$id]);$selected=$id?($stmt->fetch()?:null):null;
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf_check();
 if(!$selected){http_response_code(403);exit('You are not assigned to this design.');}
 $comment=trim((string)($_POST['internal_comment']??''));
 try{
  design_submit_internal_feedback($id,$uid,$comment);
  flash_set('success','Internal feedback sent to the project manager/admin. The client was not notified.');
  redirect('personnel/design_reviews.php?id='.$id);
 }catch(InvalidArgumentException $ex){$error=$ex->getMessage();}
}
$list=db()->prepare('SELECT t.id,t.title,t.status,t.category,t.updated_at,u.full_name AS owner_name FROM client_design_reviews r JOIN client_design_templates t ON t.id=r.template_id JOIN users u ON u.id=t.owner_user_id WHERE r.reviewer_user_id=? ORDER BY t.updated_at DESC');$list->execute([$uid]);$rows=$list->fetchAll();
page_header('Assigned project briefs','design-reviews');page_heading('Assigned project briefs','Review client construction ideas and return feedback.');
if($error):?><div class="alert alert-danger"><?=e($error)?></div><?php endif;?>
<div class="row g-4"><div class="col-lg-5"><div class="card"><div class="card-body"><h3 class="h5">My assigned briefs (<?=count($rows)?>)</h3><?php foreach($rows as $r):?><div class="py-3 border-bottom"><a class="fw-semibold" href="?id=<?=$r['id']?>"><?=e($r['title'])?></a><div class="small text-muted"><?=e($r['owner_name'])?> · <?=e(ucfirst($r['status']))?></div></div><?php endforeach;?><?php if(!$rows):?><p class="text-muted">No briefs assigned. An admin can assign client submissions to you.</p><?php endif;?></div></div></div>
<div class="col-lg-7"><?php if($selected):?><div class="card"><div class="card-body p-4"><h3 class="h5"><?=e($selected['title'])?></h3><p class="small text-muted"><?=e($selected['owner_name'])?> · <?=e($selected['owner_email'])?></p><h6>Project concept</h6><p><?=nl2br(e($selected['description']))?></p><h6>Custom requirements</h6><p><?=nl2br(e($selected['changes_requested']))?></p><p class="small text-muted">Location: <?=e($selected['location'])?> · Budget: <?=e($selected['budget'])?> · Target: <?=e($selected['timeline'])?></p>
<?php $g=db()->prepare('SELECT details_json FROM client_design_briefs WHERE template_id=?');$g->execute([$id]);$brief=json_decode((string)($g->fetchColumn()?:'{}'),true)?:[];if($brief):?><h6>Guided design details</h6><dl class="row small"><?php foreach($brief as $k=>$v):if(!is_scalar($v)||trim((string)$v)==='')continue;?><dt class="col-sm-5"><?=e(ucwords(str_replace('_',' ',$k)))?></dt><dd class="col-sm-7"><?=nl2br(e((string)$v))?></dd><?php endforeach;?></dl><?php endif;?><h6>Inspiration images</h6><div class="row g-2 mb-3"><?php foreach(design_images($id) as $im):?><div class="col-6 col-md-4"><img class="w-100 rounded" style="height:125px;object-fit:cover" src="<?=e(design_photo_url($im['stored_name']))?>" alt="Client inspiration"></div><?php endforeach;?></div>
<form method="post"><?=csrf_field()?><input type="hidden" name="id" value="<?=$id?>"><label class="form-label">Internal review comment to project manager/admin</label><textarea required minlength="5" class="form-control mb-3" name="internal_comment" maxlength="5000" rows="5" placeholder="Summarise your assessment, concerns or recommended changes."><?=e($_POST['internal_comment']??'')?></textarea><button class="btn btn-brand">Send internal feedback</button></form><div class="mt-4"><h6>Internal personnel comments</h6><?php foreach(design_internal_feedback($id) as $entry):?><div class="border-bottom py-2"><strong><?=e($entry['personnel_name'])?></strong> <small class="text-muted"><?=e($entry['created_at'])?></small><p class="mb-0 small"><?=nl2br(e($entry['comment']))?></p></div><?php endforeach;?></div><div class="mt-4"><h6>Official client-visible review history</h6><?php foreach(design_review_history($id) as $entry):?><div class="border-bottom py-2"><strong><?=e(ucwords(str_replace("_"," ",$entry["decision"])))?></strong> · <?=e($entry["reviewer_name"]??"Reviewer")?> <small class="text-muted"><?=e($entry["created_at"])?></small><p class="mb-0 small"><?=nl2br(e($entry["feedback"]))?></p></div><?php endforeach;?></div></div></div><?php else:?><div class="alert alert-info">Select an assigned brief to see the design and send feedback.</div><?php endif;?></div></div>
<?php page_footer();
