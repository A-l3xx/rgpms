<?php
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/about_content.php';
require_role('admin');

$about = rg_about_content();
$errors = [];
$labels = [
  'hero_eyebrow' => 'Banner label', 'hero_heading' => 'Banner headline',
  'hero_accent' => 'Banner highlighted headline', 'hero_description' => 'Banner description',
  'section_eyebrow' => 'Introduction label', 'section_heading' => 'Introduction heading',
  'section_description' => 'Introduction description',
  'feature_1_title' => 'Approach heading', 'feature_1_description' => 'Approach description',
  'feature_2_title' => 'Communication heading', 'feature_2_description' => 'Communication description',
  'feature_3_title' => 'Accountability heading', 'feature_3_description' => 'Accountability description',
  'feature_4_title' => 'Project diversity heading', 'feature_4_description' => 'Project diversity description',
  'promise_heading' => 'Our promise heading', 'promise_description' => 'Our promise description',
  'closing_heading' => 'Final section heading',
];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $next = $about;
  foreach ($labels as $key => $label) {
    $value = trim((string)($_POST[$key] ?? ''));
    $limit = str_contains($key, 'description') ? 1200 : 160;
    if ($value === '' || mb_strlen($value) > $limit) {
      $errors[] = "$label is required and must be $limit characters or fewer.";
    } else {
      $next[$key] = $value;
    }
  }
  if (isset($_FILES['banner_image']) && $_FILES['banner_image']['error'] !== UPLOAD_ERR_NO_FILE) {
    $file = $_FILES['banner_image'];
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 6 * 1024 * 1024) {
      $errors[] = 'Banner image must upload successfully and be no larger than 6 MB.';
    } else {
      $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
      $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
      $size = @getimagesize($file['tmp_name']);
      if (!$ext || !$size || $size[0] < 400 || $size[1] < 240) {
        $errors[] = 'Upload a valid JPG, PNG or WEBP photograph of at least 400 × 240 pixels.';
      } elseif (!$errors) {
        $newName = 'about_' . bin2hex(random_bytes(12)) . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], __DIR__ . '/../uploads/gallery/' . $newName)) {
          $errors[] = 'Could not save the photo. Check uploads/gallery permissions.';
        } else {
          $next['banner_image'] = 'uploads/gallery/' . $newName;
        }
      }
    }
  }
  if (isset($_POST['restore_banner'])) $next['banner_image'] = '';
  if (!$errors) {
    $dest = rg_about_path();
    $temp = tempnam(dirname($dest), '.about_');
    if ($temp === false) {
      $errors[] = 'Storage is not writable. Please check storage folder permissions.';
    } else {
      $encoded = json_encode($next, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
      if (file_put_contents($temp, $encoded, LOCK_EX) === false || !rename($temp, $dest)) {
        $errors[] = 'Could not save changes. Check storage folder permissions.';
        @unlink($temp);
      } else {
        flash_set('success', 'About Us updated successfully.');
        redirect('admin/about_manage.php');
      }
    }
  }
  $about = $next;
}
page_header('Edit About Us', 'about-manage');
page_heading('About Us', 'Manage the company information displayed on your public website.');
?>
<div class="d-flex justify-content-end mb-3"><a class="btn btn-outline-primary" href="<?= BASE_URL ?>/about.php" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right me-1"></i> Preview public About Us</a></div>
<?php if ($errors): ?><div class="alert alert-danger"><strong>Please correct the following:</strong><ul class="mb-0"><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="row g-4 mb-5">
<?= csrf_field() ?>
<?php
$sections = [
  'Banner and introduction' => ['hero_eyebrow','hero_heading','hero_accent','hero_description','section_eyebrow','section_heading','section_description'],
  'What we do' => ['feature_1_title','feature_1_description','feature_2_title','feature_2_description','feature_3_title','feature_3_description','feature_4_title','feature_4_description'],
  'Promise and contact section' => ['promise_heading','promise_description','closing_heading'],
];
foreach ($sections as $heading => $keys): ?>
  <div class="col-12"><div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4">
    <h2 class="h5 fw-bold mb-3"><?= e($heading) ?></h2>
    <div class="row g-3">
      <?php foreach ($keys as $key): $long = str_contains($key, 'description'); ?>
      <div class="col-12 <?= $long ? '' : 'col-lg-6' ?>">
        <label class="form-label fw-semibold" for="<?= e($key) ?>"><?= e($labels[$key]) ?></label>
        <?php if ($long): ?>
        <textarea class="form-control" rows="3" id="<?= e($key) ?>" name="<?= e($key) ?>" maxlength="1200" required><?= e($about[$key]) ?></textarea>
        <?php else: ?>
        <input class="form-control" type="text" id="<?= e($key) ?>" name="<?= e($key) ?>" maxlength="160" value="<?= e($about[$key]) ?>" required>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
  </div></div></div>
<?php endforeach; ?>
<div class="col-12"><div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4">
  <h2 class="h5 fw-bold">Banner photograph</h2>
  <p class="text-muted small">Upload an image for the public About Us banner. Leave empty to keep the current image.</p>
  <?php if ($about['banner_image']): ?><img class="img-fluid rounded-3 mb-3" style="max-height:240px" src="<?= e(BASE_URL . '/' . $about['banner_image']) ?>" alt="Current About Us banner"><?php endif; ?>
  <input class="form-control" type="file" name="banner_image" accept="image/jpeg,image/png,image/webp">
  <div class="form-check mt-3"><input class="form-check-input" type="checkbox" id="restore_banner" name="restore_banner" value="1"><label class="form-check-label" for="restore_banner">Use original About Us background instead</label></div>
</div></div></div>
<div class="col-12 d-flex flex-wrap gap-2 justify-content-end"><a class="btn btn-outline-secondary" href="<?= BASE_URL ?>/admin/dashboard.php">Cancel</a><button class="btn btn-primary px-4" type="submit"><i class="bi bi-check2-circle me-1"></i> Save About Us</button></div>
</form>
<?php page_footer(); ?>
