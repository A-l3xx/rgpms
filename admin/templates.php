<?php
require_once __DIR__.'/../includes/layout.php';
require_once __DIR__.'/../includes/project_templates.php';
require_role('admin');
require_once __DIR__.'/../includes/image_upload.php';
$path=__DIR__.'/../data/project_templates.json';$items=rg_templates_all();$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf_check();$action=(string)($_POST['action']??'save');$id=preg_replace('/[^a-z0-9-]/','',strtolower((string)($_POST['id']??'')));
 if($action==='delete'){$items=array_values(array_filter($items,fn($x)=>$x['id']!==$id));}
 else{
  $title=trim((string)($_POST['title']??''));$category=trim((string)($_POST['category']??''));$description=trim((string)($_POST['description']??''));$image=trim((string)($_POST['existing_image']??''));$active=isset($_POST['active']);
    $uploaded = rg_upload_public_image('image', 'template', $error);
  if ($uploaded !== null) $image = $uploaded;
  if(!$title||mb_strlen($title)>150||!$category||mb_strlen($category)>100||mb_strlen($description)>1500||!rg_template_image_ok($image))$error='Provide a title, category and valid photograph (max 6 MB).';
  if(!$error){if(!$id)$id='template-'.bin2hex(random_bytes(6));$existing=null;foreach($items as $x)if($x['id']===$id)$existing=$x;
   $item=['id'=>$id,'title'=>$title,'category'=>$category,'description'=>$description,'image'=>$image,'features'=>[],'active'=>$active,'is_reference'=>true];
   $items=array_values(array_filter($items,fn($x)=>$x['id']!==$id));array_unshift($items,$item);}
 }
 if(!$error){$tmp=$path.'.'.bin2hex(random_bytes(4)).'.tmp';$json=json_encode($items,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);if(file_put_contents($tmp,$json,LOCK_EX)===false||!rename($tmp,$path))$error='Save failed. Check data folder permissions.';else{flash_set('success','Project templates updated.');redirect('admin/templates.php');}}
}
$edit=null;foreach($items as $t)if($t['id']===($_GET['edit']??''))$edit=$t;
page_header('Project template manager','templates-admin');page_heading('Project templates','Manage customer-selectable construction ideas and customization requests');
?>
<div class="row g-4"><div class="col-lg-5"><div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4"><h4><?= $edit?'Edit template':'Add project template'?></h4><p class="text-muted small">Templates are illustrative examples; they do not imply the company built the pictured design.</p><?php if($error):?><div class="alert alert-danger"><?=e($error)?></div><?php endif;?>
<form method="post" enctype="multipart/form-data"><?=csrf_field()?><input type="hidden" name="id" value="<?=e($edit['id']??'')?>"><label class="form-label mt-3">Template name</label><input required maxlength="150" class="form-control" name="title" value="<?=e($edit['title']??'')?>"><label class="form-label mt-3">Category</label><select name="category" class="form-select"><?php foreach(['Residential','Commercial','Renovation','Civil','Other'] as $c):?><option value="<?=e($c)?>" <?=($edit['category']??'')===$c?'selected':''?>><?=e($c)?></option><?php endforeach;?></select><label class="form-label mt-3">Description</label><textarea name="description" maxlength="1500" rows="4" class="form-control"><?=e($edit['description']??'')?></textarea><input type="hidden" name="existing_image" value="<?=e($edit['image']??'')?>"><label class="form-label mt-3">Upload reference photo (JPG, PNG, WEBP, max 6MB)</label><input type="file" accept="image/jpeg,image/png,image/webp" class="form-control" name="image" <?= $edit?'':'required' ?>><div class="form-check mt-3"><input type="checkbox" class="form-check-input" id="active" name="active" <?= !$edit||!empty($edit['active'])?'checked':''?>><label class="form-check-label" for="active">Published</label></div><button class="btn btn-primary w-100 mt-4">Save template</button><?php if($edit):?><a class="btn btn-link w-100" href="templates.php">Cancel</a><?php endif;?></form></div></div></div>
<div class="col-lg-7"><div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4"><h4>Project templates (<?=count($items)?>)</h4><a href="<?=BASE_URL?>/templates.php" target="_blank" rel="noopener">View public templates</a><?php foreach($items as $t):?><div class="d-flex gap-3 align-items-center py-3 border-bottom"><img src="<?=e(rg_template_image_url($t['image']))?>" alt="" style="width:110px;height:76px;object-fit:cover;border-radius:10px"><div class="flex-grow-1"><strong><?=e($t['title'])?></strong><div class="small text-muted"><?=e($t['category'])?> · <?=!empty($t['active'])?'Published':'Draft'?></div><a href="?edit=<?=urlencode($t['id'])?>">Edit</a></div><form method="post" onsubmit="return confirm('Delete this template?')"><?=csrf_field()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=e($t['id'])?>"><button class="btn btn-outline-danger btn-sm">Delete</button></form></div><?php endforeach;?></div></div></div></div>
<?php page_footer();?>
