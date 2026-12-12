<?php
require_once __DIR__.'/includes/layout.php';
require_once __DIR__.'/includes/project_templates.php';
require_once __DIR__.'/includes/enquiries.php';
$id=(string)($_GET['template']??$_POST['template']??'');
$template=rg_template_by_id($id);
if(!$template){http_response_code(404);page_header('Template not found','templates');echo '<main class="container py-5"><h1>Template not available</h1><a href="'.BASE_URL.'/templates.php">Browse templates</a></main>';page_footer();exit;}
$error='';$success=false;
$fields=['name'=>'','email'=>'','phone'=>'','location'=>'','changes'=>'','budget'=>'','timeline'=>''];
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf_check();
 foreach($fields as $k=>$v)$fields[$k]=trim((string)($_POST[$k]??''));
 if(trim((string)($_POST['website']??''))!==''){http_response_code(400);exit('Invalid request');}
 if(strlen($fields['name'])<2||strlen($fields['name'])>120||!filter_var($fields['email'],FILTER_VALIDATE_EMAIL)||strlen($fields['email'])>200||strlen($fields['phone'])>45||strlen($fields['location'])>160||strlen($fields['changes'])<12||strlen($fields['changes'])>3000||strlen($fields['budget'])>80||strlen($fields['timeline'])>90){$error='Enter your name, valid email and a description of your requested changes (12 characters minimum).';}
 elseif(!empty($_SESSION['last_template_enquiry'])&&time()-$_SESSION['last_template_enquiry']<60){$error='Please wait a minute before submitting another request.';}
 else{
  $details="Template: {$template['title']} ({$template['id']})\nChanges: {$fields['changes']}\nBudget: {$fields['budget']}\nPreferred timeline: {$fields['timeline']}";
  $success=rg_enquiries_save(['id'=>bin2hex(random_bytes(8)),'created_at'=>date('c'),'name'=>$fields['name'],'email'=>$fields['email'],'phone'=>$fields['phone'],'type'=>'Project template customization','location'=>$fields['location'],'message'=>$details,'template_id'=>$template['id'],'status'=>'New']);
  if($success)$_SESSION['last_template_enquiry']=time();else $error='Unable to save the request. Please contact us directly.';
 }
}
page_header('Customize a project','templates');
?>
<style>.rgt-request{padding:65px 0;background:#f8fafc}.rgt-request-grid{display:grid;grid-template-columns:.85fr 1.15fr;gap:32px}.rgt-request .rgt-panel{background:#fff;padding:32px;border-radius:16px;border:1px solid #e2e8f0}.rgt-request img{width:100%;height:280px;object-fit:cover;border-radius:12px}.rgt-request label{font-weight:650;margin:17px 0 6px;display:block}.rgt-request .form-control{padding:12px}@media(max-width:800px){.rgt-request-grid{grid-template-columns:1fr}}</style>
<section class="rgt-request"><div class="container"><a href="<?=BASE_URL?>/templates.php" class="text-decoration-none">← All project templates</a><h1 class="fw-bold my-4">Customize your project</h1><div class="rgt-request-grid"><aside class="rgt-panel"><img src="<?=e(rg_template_image_url($template['image']))?>" alt="<?=e($template['title'])?>"><h2 class="h4 mt-4"><?=e($template['title'])?></h2><p class="text-muted"><?=e($template['description'])?></p><p class="small text-muted">Illustrative design reference only. Submitting a request does not create a construction contract or guarantee a price.</p></aside><div class="rgt-panel"><h2 class="h4">Tell us what you'd change</h2><p class="text-muted">For example: add a bedroom, change the roofline, adjust floor space, use different finishes or request accessible features.</p>
<?php if($success):?><div class="alert alert-success">Your customization request was received. Our team can review it from the admin Website Enquiries page.</div><?php else:?>
<?php if($error):?><div class="alert alert-danger"><?=e($error)?></div><?php endif;?>
<form method="post"><?=csrf_field()?><input type="hidden" name="template" value="<?=e($template['id'])?>"><div style="position:absolute;left:-10000px" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>
<div class="row"><div class="col-md-6"><label for="name">Full name *</label><input required maxlength="120" id="name" name="name" class="form-control" value="<?=e($fields['name'])?>"></div><div class="col-md-6"><label for="email">Email *</label><input required type="email" maxlength="200" id="email" name="email" class="form-control" value="<?=e($fields['email'])?>"></div><div class="col-md-6"><label for="phone">Phone</label><input id="phone" maxlength="45" name="phone" class="form-control" value="<?=e($fields['phone'])?>"></div><div class="col-md-6"><label for="location">Project location</label><input id="location" maxlength="160" name="location" class="form-control" value="<?=e($fields['location'])?>"></div></div>
<label for="changes">What would you change? *</label><textarea required minlength="12" maxlength="3000" rows="6" class="form-control" id="changes" name="changes" placeholder="Describe the layout, rooms, finishes and other changes you need."><?=e($fields['changes'])?></textarea>
<div class="row"><div class="col-md-6"><label for="budget">Estimated budget (optional)</label><input maxlength="80" id="budget" name="budget" class="form-control" value="<?=e($fields['budget'])?>"></div><div class="col-md-6"><label for="timeline">Preferred start (optional)</label><input maxlength="90" id="timeline" name="timeline" class="form-control" value="<?=e($fields['timeline'])?>"></div></div>
<button class="btn btn-primary mt-4 px-4 py-3" type="submit">Send customization request</button></form><?php endif;?></div></div></div></section>
<?php page_footer();?>
