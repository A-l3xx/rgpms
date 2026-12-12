<?php
require_once __DIR__.'/../includes/layout.php';
require_once __DIR__.'/../includes/enquiries.php';
require_role('admin');
$rows=rg_enquiries_read();
page_header('Website enquiries','enquiries');
?>
<h1 class="h3 fw-bold mb-2">Website enquiries</h1><p class="text-muted mb-4">New project enquiries submitted through the public Contact Us page. These messages are stored locally on this installation and are not emailed automatically.</p>
<?php if(!$rows):?><div class="alert alert-info">No enquiries have been submitted yet.</div><?php endif;?>
<div class="row g-3"><?php foreach($rows as $r):?><div class="col-12 col-xl-6"><article class="card shadow-sm h-100"><div class="card-body"><div class="d-flex justify-content-between gap-2"><h2 class="h5 mb-1"><?=e($r['name']??'')?></h2><small class="text-muted"><?=e($r['created_at']??'')?></small></div><p class="text-muted small mb-3"><?=e($r['type']?:'General enquiry')?> · <?=e($r['location']?:'Location not provided')?></p><p style="white-space:pre-wrap;overflow-wrap:anywhere"><?=e($r['message']??'')?></p><hr><a href="mailto:<?=e($r['email']??'')?>"><?=e($r['email']??'')?></a><?php if(!empty($r['phone'])):?> <span class="ms-3"><?=e($r['phone'])?></span><?php endif;?></div></article></div><?php endforeach;?></div>
<?php page_footer(); ?>
