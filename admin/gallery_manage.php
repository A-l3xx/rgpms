<?php
require_once __DIR__.'/../includes/layout.php';
require_once __DIR__.'/../includes/home_gallery.php';
require_role('admin');
require_once __DIR__.'/../includes/image_upload.php';
$path=__DIR__.'/../data/home_gallery.json'; $items=rg_home_gallery(); $error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf_check();$action=$_POST['action']??'save';$id=preg_replace('/[^a-z0-9-]/','',strtolower((string)($_POST['id']??'')));
 if($action==='delete'){$items=array_values(array_filter($items,fn($x)=>$x['id']!==$id));}
 else {
  $title=trim((string)($_POST['title']??''));$category=trim((string)($_POST['category']??''));$projectId=trim((string)($_POST['project_id']??''));
  $image=trim((string)($_POST['existing_image']??''));
    $uploaded = rg_upload_public_image('image', 'gallery', $error);
  if ($uploaded !== null) $image = $uploaded;
  if(!preg_match('~^https://images\.unsplash\.com/photo-[a-zA-Z0-9-]+\?[-&=a-zA-Z0-9]+$~',$image)&&!(preg_match('~^uploads/gallery/[a-zA-Z0-9_.-]+\.(jpg|jpeg|png|webp)$~i',$image)&&is_file(__DIR__.'/../'.$image)))$error='Select a valid gallery photograph.';
  if($title===''||mb_strlen($title)>140||mb_strlen($category)>70)$error='Provide a valid gallery title and category.';
  if(!$error){if(!$id)$id='gallery-'.bin2hex(random_bytes(7));$entry=['id'=>$id,'title'=>$title,'category'=>$category,'image'=>$image,'project_id'=>$projectId];$items=array_values(array_filter($items,fn($x)=>$x['id']!==$id));
   if(($_POST['position']??'last')==='first')array_unshift($items,$entry);else $items[]=$entry;}
 }
 if(!$error){$tmp=$path.'.'.bin2hex(random_bytes(5)).'.tmp';if(file_put_contents($tmp,json_encode($items,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),LOCK_EX)===false||!rename($tmp,$path))$error='Cannot save gallery. Check data folder permissions.';else{flash_set('success','Homepage gallery saved.');redirect('admin/gallery_manage.php');}}
}
$edit=null;foreach($items as $item)if($item['id']===($_GET['edit']??''))$edit=$item;
page_header('Homepage Gallery','gallery-manage');page_heading('Homepage gallery','Add, edit and remove images shown on your public homepage');
?>
<div class="row g-4"><div class="col-lg-5"><div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4"><h4><?= $edit?'Edit gallery photo':'Add gallery photo' ?></h4><?php if($error):?><div class="alert alert-danger"><?=e($error)?></div><?php endif; ?>
<form method="post" enctype="multipart/form-data"><?=csrf_field()?><input type="hidden" name="id" value="<?=e($edit['id']??'')?>"><input type="hidden" name="existing_image" value="<?=e($edit['image']??'')?>">
<label class="form-label mt-3">Caption / project name</label><input class="form-control" maxlength="140" name="title" required value="<?=e($edit['title']??'')?>">
<label class="form-label mt-3">Category</label><input class="form-control" maxlength="70" name="category" value="<?=e($edit['category']??'Residential')?>">
<label class="form-label mt-3">Related portfolio project (optional)</label><select class="form-select" name="project_id"><option value="">No linked project</option><?php foreach(rg_public_projects() as $project):?><option value="<?=e($project['id'])?>" <?=($edit['project_id']??'')===$project['id']?'selected':''?>><?=e($project['title'])?></option><?php endforeach;?></select>
<label class="form-label mt-3">Upload photo (JPG, PNG, WEBP; max 6MB)</label><input type="file" class="form-control" name="image" accept="image/jpeg,image/png,image/webp" <?= $edit?'':'required' ?>>
<label class="form-label mt-3">Placement</label><select name="position" class="form-select"><option value="last">End of gallery</option><option value="first">Beginning of gallery</option></select>
<button class="btn btn-primary w-100 mt-4">Save gallery photo</button><?php if($edit):?><a class="btn btn-link w-100" href="gallery_manage.php">Cancel</a><?php endif;?></form>
</div></div></div><div class="col-lg-7"><div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4"><h4>Homepage photos (<?=count($items)?>)</h4><p class="text-muted small">Arrange images by editing an item and choosing placement. Images are illustrative unless verified as company work.</p><?php foreach($items as $item):?><div class="d-flex align-items-center gap-3 py-3 border-bottom"><img alt="" src="<?=e(str_starts_with($item['image'],'uploads/')?BASE_URL.'/'.$item['image']:$item['image'])?>" style="width:110px;height:76px;object-fit:cover;border-radius:8px"><div class="flex-grow-1"><strong><?=e($item['title'])?></strong><div class="small text-muted"><?=e($item['category'])?></div><a href="?edit=<?=urlencode($item['id'])?>">Edit</a></div><form method="post" onsubmit="return confirm('Remove this photo from the homepage?')"><?=csrf_field()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=e($item['id'])?>"><button class="btn btn-sm btn-outline-danger">Delete</button></form></div><?php endforeach;?></div></div></div></div>
<?php page_footer(); ?>
