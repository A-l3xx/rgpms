<?php
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/public_projects.php';
require_once __DIR__ . '/includes/home_gallery.php';
$showcase = array_slice(rg_public_projects(), 0, 6);
page_header('Construction & Project Management', 'home');
?>
<div class="rg-new-home rg-refresh">
<section class="rg-projects-hero rg-home-banner">
  <div class="container">
    <span class="rg-kick">RGPMS / CONSTRUCTION</span>
    <h1>Built with purpose.<br><em>Delivered with care.</em></h1>
    <p>From custom homes to commercial developments, we bring careful planning, clear communication and quality-focused construction to every stage of the project.</p>
    <div class="rg-home-banner-actions">
      <a class="rg-primary" href="<?=BASE_URL?>/contact.php">Start a project <i class="bi bi-arrow-up-right"></i></a>
      <a class="rg-home-banner-secondary" href="<?=BASE_URL?>/projects.php">Explore projects <i class="bi bi-arrow-right"></i></a>
    </div>
    
  </div>
</section>
<section class="rg-ref-intro"><div class="container rg-ref-intro-grid"><span class="rg-ref-label">WHO WE ARE</span><div><h2>Building confidence<br>at every stage.</h2><p>RGPMS combines construction capability with a project-management approach designed to keep scope, progress and communication connected.</p><a href="<?=BASE_URL?>/about.php" class="rg-ref-inline">Discover our company <i class="bi bi-arrow-up-right"></i></a></div><div class="rg-ref-intro-panel"><i class="bi bi-buildings"></i><strong>Your vision.<br>Our structured approach.</strong><span>Residential · Commercial · Civil</span></div></div></section>
<section class="rg-ref-services"><div class="container"><div class="rg-ref-sectionhead"><div><span class="rg-ref-label">OUR EXPERTISE</span><h2>Construction services<br>for every ambition.</h2></div><p>Explore our core capabilities, from new homes to commercial structures and site development.</p></div><div class="rg-ref-service-grid">
<?php $services=[['bi-house-door','Residential construction','New homes, additions, extensions and tailored building work.'],['bi-buildings','Commercial construction','Professional workspaces, buildings and practical development solutions.'],['bi-tools','Renovations & finishes','Upgrades, alterations, interior improvements and detailed finishing.'],['bi-cone-striped','Civil & site works','Site preparation, concrete works and supporting infrastructure.']];foreach($services as $i=>$s):?>
<a class="rg-ref-service" href="<?=BASE_URL?>/contact.php"><div class="rg-ref-service-top"><i class="bi <?=e($s[0])?>"></i><span>0<?=$i+1?></span></div><h3><?=e($s[1])?></h3><p><?=e($s[2])?></p><span class="rg-ref-service-link">Discuss this service <i class="bi bi-arrow-up-right"></i></span></a>
<?php endforeach;?></div></div></section>
<section id="our-work" class="rg-home-section rg-featured-projects rg-ref-projects"><div class="container">
<div class="rg-head"><div><span class="rg-kick">FEATURED PORTFOLIO</span><h2>Inspiration for what comes next.</h2></div><div><p class="rg-section-intro">Browse architecture and construction references. Actual completed RG projects can be featured here once verified photographs are available.</p><a class="rg-view-link" href="<?= BASE_URL ?>/projects.php">All projects <i class="bi bi-arrow-up-right"></i></a></div></div>
<div class="rg-portfolio-grid">
<?php foreach($showcase as $item): ?><a class="rg-portfolio-card" href="<?= BASE_URL ?>/projects.php#<?= e($item['id']) ?>"><div class="rg-portfolio-image"><img loading="lazy" src="<?= e(str_starts_with($item['cover'],'uploads/')?BASE_URL.'/'.$item['cover']:$item['cover']) ?>" alt="<?= e($item['title']) ?>"></div><div class="rg-portfolio-info"><small><?= e($item['category'] ?? 'Construction') ?></small><h3><?= e($item['title']) ?></h3><span>View project photographs <i class="bi bi-arrow-up-right"></i></span></div></a><?php endforeach; ?>
</div></div></section>
<section class="rg-ref-services" style="background:#eff6ff"><div class="container"><div class="rg-ref-sectionhead"><div><span class="rg-ref-label">PROJECT TEMPLATES</span><h2>Love a design?<br>Make it your own.</h2></div><div><p>Choose an illustrative home or construction concept, then tell us how you'd change the layout, finishes, size or features.</p><a class="btn btn-primary" href="<?=e(BASE_URL)?>/<?= !empty($_SESSION['rgpms_logins']['client']) ? 'client/company_templates.php' : 'templates.php' ?>">Explore project templates <i class="bi bi-arrow-right"></i></a></div></div></div></section>
<section class="rg-ref-process"><div class="container"><div class="rg-ref-sectionhead"><div><span class="rg-ref-label">OUR PROCESS</span><h2>A clearer journey<br>from plan to handover.</h2></div><p>Designed to keep decisions, documentation and milestones visible throughout the project lifecycle.</p></div><div class="rg-ref-timeline">
<?php $steps=[['01','Consult','Share your requirements, ideas and constraints.'],['02','Plan','Review scope, materials, budget and next steps.'],['03','Deliver','Track works and communicate progress.'],['04','Handover','Review results and close out agreed work.']];foreach($steps as $s):?><article><span><?=e($s[0])?></span><h3><?=e($s[1])?></h3><p><?=e($s[2])?></p></article><?php endforeach;?></div></div></section>
<section class="rg-home-section rg-light rg-ref-gallery" id="gallery"><div class="container"><div class="rg-head"><div><span class="rg-kick">GALLERY</span><h2>A closer look at design possibilities.</h2></div><p>Explore residential and commercial ideas, then tell us about your next build.</p></div><div class="rg-portfolio-grid"><?php foreach(rg_home_gallery() as $photo):?><a href="<?=BASE_URL?>/projects.php<?=!empty($photo['project_id'])?'#'.rawurlencode($photo['project_id']):''?>" class="rg-portfolio-card"><div class="rg-portfolio-image"><img loading="lazy" src="<?=e(str_starts_with($photo['image'],'uploads/')?BASE_URL.'/'.$photo['image']:$photo['image'])?>" alt="<?=e($photo['title'])?>"></div><div class="rg-portfolio-info"><small><?=e($photo['category'])?></small><h3><?=e($photo['title'])?></h3></div></a><?php endforeach;?></div><a class="rg-primary" href="<?=BASE_URL?>/projects.php">View full portfolio <i class="bi bi-arrow-right"></i></a></div></section>
<section class="rg-ref-portal"><div class="container rg-ref-portal-grid"><div><span class="rg-ref-label">PROJECT WORKSPACE</span><h2>Your project, within reach.</h2><p>Already working with RGPMS? Sign in to view your assigned project details, requests and available updates.</p></div><a class="rg-ref-btn" href="<?=BASE_URL?>/login.php">Sign In <i class="bi bi-arrow-up-right"></i></a></div></section>
<section class="rg-ref-final"><div class="container rg-ref-final-grid"><div><span class="rg-ref-label">GET IN TOUCH</span><h2>Let’s build<br>something meaningful.</h2><p>Tell us what you have in mind, where your project is located and what you hope to achieve. Start the conversation today.</p><a class="rg-ref-btn" href="<?=BASE_URL?>/contact.php">Contact Us <i class="bi bi-arrow-up-right"></i></a></div><div class="rg-ref-final-card"><div><i class="bi bi-envelope"></i><span>EMAIL</span><a href="mailto:<?=e(COMPANY_EMAIL)?>"><?=e(COMPANY_EMAIL)?></a></div><div><i class="bi bi-telephone"></i><span>PHONE</span><a href="tel:<?=preg_replace('/[^+0-9]/','',COMPANY_PHONE)?>"><?=e(COMPANY_PHONE)?></a></div><div><i class="bi bi-geo-alt"></i><span>LOCATION</span><strong><?=e(COMPANY_ADDRESS)?></strong></div></div></div></section>
</div>
<?php page_footer(); ?>
