<?php
require_once __DIR__.'/../includes/layout.php';
require_once __DIR__.'/../includes/public_projects.php';
require_role('admin');
require_once __DIR__.'/../includes/image_upload.php';
$path=__DIR__.'/../data/public_projects.json';
$items=rg_public_projects(); $error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf_check(); $action=$_POST['action']??'save'; $id=preg_replace('/[^a-z0-9-]/','', strtolower((string)($_POST['id']??'')));
 if($action==='delete') { $items=array_values(array_filter($items,fn($x)=>$x['id']!==$id)); }
 else {
  $title=trim((string)($_POST['title']??''));$category=trim((string)($_POST['category']??''));$desc=trim((string)($_POST['description']??''));
  $verified=isset($_POST['verified']);
  if(!$title||!$category||mb_strlen($title)>150||mb_strlen($category)>90||mb_strlen($desc)>1800) $error='Please enter a title, category and valid description.';
  // Portfolio photos are managed through file uploads only. Existing photos
  // are retained when editing unless a replacement is uploaded.
  $photos=[];
    $uploaded = rg_upload_public_image('photo', 'portfolio', $error);
  if ($uploaded !== null) $photos[] = $uploaded;
  $original=null;foreach($items as $item)if($item['id']===$id){$original=$item;break;}
  if(!$photos&&$original)$photos=$original['images'];
  if(!$photos)$error='At least one photo is required.';
  if(!$error){if(!$id)$id='project-'.bin2hex(random_bytes(5));
   $entry=['id'=>$id,'title'=>$title,'category'=>$category,'status'=>$verified?'Completed RG project':'Illustrative photography','description'=>$desc,'cover'=>$photos[0],'images'=>array_values(array_unique($photos))];
   $items=array_values(array_filter($items,fn($x)=>$x['id']!==$id));array_unshift($items,$entry);
  }
 }
 if(!$error){$json=json_encode($items,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);$tmp=$path.'.'.bin2hex(random_bytes(4)).'.tmp';
  if(file_put_contents($tmp,$json,LOCK_EX)===false || !rename($tmp,$path))$error='Could not save portfolio. Check write permissions for data/public_projects.json.';
  else {flash_set('success','Public portfolio updated.');redirect('admin/portfolio.php');}}
}
$editId=$_GET['edit']??'';$edit=null;foreach($items as $i)if($i['id']===$editId)$edit=$i;
page_header('Portfolio management','portfolio');page_heading('Public portfolio','Add, edit, publish and remove website project examples');
?>
<div class="row g-4"><div class="col-lg-5"><div class="card shadow-sm border-0 rounded-4"><div class="card-body p-4"><h4><?= $edit?'Edit project':'Add portfolio project' ?></h4>
<?php if($error):?><div class="alert alert-danger"><?=e($error)?></div><?php endif;?>
<form method="post" enctype="multipart/form-data"><?=csrf_field()?><input type="hidden" name="id" value="<?=e($edit['id']??'')?>">
<label class="form-label mt-3">Project title</label><input name="title" maxlength="150" required class="form-control" value="<?=e($edit['title']??'')?>">
<label class="form-label mt-3">Category</label><select name="category" class="form-select"><?php foreach(['Residential Construction','Commercial Construction','Renovation & Remodeling','Interior Design','Architectural Design','Civil & Infrastructure','Other'] as $c):?><option value="<?=e($c)?>" <?=($edit['category']??'')===$c?'selected':''?>><?=e($c)?></option><?php endforeach;?></select>
<label class="form-label mt-3">Description</label><textarea name="description" maxlength="1800" rows="4" class="form-control"><?=e($edit['description']??'')?></textarea>
<label class="form-label mt-3">Upload image</label><input type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="form-control"><small class="text-muted">Max 6MB. New image becomes the main cover.</small>

<div class="form-check my-3"><input type="checkbox" class="form-check-input" name="verified" id="verified" <?=($edit&&($edit['status']??'')==='Completed RG project')?'checked':''?>><label class="form-check-label" for="verified">I confirm this is a real completed RGPMS project and we have permission to show these photos.</label></div>
<button class="btn btn-brand w-100">Save and publish</button><?php if($edit):?><a href="<?=BASE_URL?>/admin/portfolio.php" class="btn btn-link w-100">Cancel edit</a><?php endif;?></form>
</div></div></div><div class="col-lg-7"><div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4"><h4>Published project entries (<?=count($items)?>)</h4><p class="text-muted">Public website entries are separate from confidential client projects.</p>
<?php foreach($items as $item):?><div class="d-flex gap-3 border-bottom py-3 align-items-center"><img src="<?=e(str_starts_with($item['cover'],'uploads/')?BASE_URL.'/'.$item['cover']:$item['cover'])?>" style="width:105px;height:72px;object-fit:cover;border-radius:8px" alt=""><div class="flex-grow-1"><strong><?=e($item['title'])?></strong><div class="small text-muted">Category: <?=e($item['category'] ?? 'Other')?></div><a class="small" href="?edit=<?=urlencode($item['id'])?>">Edit</a></div><form method="post" onsubmit="return confirm('Remove this public project?')"><?=csrf_field()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=e($item['id'])?>"><button class="btn btn-sm btn-outline-danger">Delete</button></form></div><?php endforeach;?></div></div></div></div>
<?php page_footer(); ?>