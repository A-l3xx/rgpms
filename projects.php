<?php
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/public_projects.php';
$projects = rg_public_projects();
$categories = array_values(array_unique(array_map(static fn($p)=>$p['category'] ?? 'Other',$projects)));
page_header('Construction projects', 'public-projects');
?>
<div class="rg-public-projects">
<section class="rg-projects-hero rg-portfolio-banner"><div class="container"><span class="rg-kick">RGPMS / PORTFOLIO</span><h1>Our projects.<br><em>Built with purpose.</em></h1><p>Explore residential homes, contemporary interiors and commercial construction inspiration. This gallery showcases design references, not completed RGPMS construction projects.</p><a href="<?= BASE_URL ?>/index.php#contact" class="rg-primary">Start a project <i class="bi bi-arrow-up-right"></i></a></div></section>
<section class="rg-projects-main"><div class="container"><div class="rg-projects-intro"><div><span class="rg-kick">PORTFOLIO COLLECTION</span><h2>Explore the work</h2></div><p>Browse residential, interior and commercial construction concepts, organised by category.</p></div>
<div class="rg-filter-bar" role="group" aria-label="Filter by project category"><button type="button" class="active" data-rg-filter="all" aria-pressed="true">All projects</button><?php foreach($categories as $cat): ?><button type="button" data-rg-filter="<?= e($cat) ?>" aria-pressed="false"><?= e($cat) ?></button><?php endforeach; ?></div>
<div class="rg-public-grid"><?php foreach($projects as $p): ?>
<article class="rg-detail-project" id="<?= e($p['id']) ?>" data-rg-category="<?= e($p['category']) ?>">
<div class="rg-detail-cover"><img src="<?= e(str_starts_with($p['cover'],'uploads/')?BASE_URL.'/'.$p['cover']:$p['cover']) ?>" loading="lazy" alt="<?= e($p['title']) ?>"></div>
<div class="rg-detail-body"><span class="rg-detail-type"><?= e($p['category']) ?></span><h3><?= e($p['title']) ?></h3><p><?= e($p['description'] ?? '') ?></p><div class="rg-detail-thumbs"><?php foreach($p['images'] as $img): ?><a href="<?= e(str_starts_with($img,'uploads/')?BASE_URL.'/'.$img:$img) ?>" target="_blank" rel="noopener" aria-label="Open photograph of <?= e($p['title']) ?>"><img src="<?= e(str_starts_with($img,'uploads/')?BASE_URL.'/'.$img:$img) ?>" loading="lazy" alt="<?= e($p['title']) ?> project photograph"></a><?php endforeach; ?></div></div>
</article><?php endforeach; ?></div>
<div class="rg-projects-callout"><div><span class="rg-kick">RESIDENTIAL PROJECTS</span><h2>Completed houses &amp; residential builds</h2><p>These images are illustrative only. Add photos and verified details of completed RGPMS builds to publish authentic case studies here.</p></div><a class="rg-primary" href="<?= BASE_URL ?>/index.php#contact">Discuss a house build <i class="bi bi-arrow-up-right"></i></a></div>
</div></section></div>
<script>document.querySelectorAll('[data-rg-filter]').forEach(function(btn){btn.addEventListener('click',function(){var category=btn.dataset.rgFilter;document.querySelectorAll('[data-rg-filter]').forEach(function(b){b.classList.toggle('active',b===btn);b.setAttribute('aria-pressed',b===btn?'true':'false');});document.querySelectorAll('[data-rg-category]').forEach(function(el){el.hidden=category!=='all'&&el.dataset.rgCategory!==category;});});});</script>
<?php page_footer(); ?>
