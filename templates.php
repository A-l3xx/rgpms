<?php
require_once __DIR__.'/includes/layout.php';
require_once __DIR__.'/includes/project_templates.php';
$items = rg_published_templates();
// Public templates stay accessible even if a portal role is signed in.
$viewerRole = null;
foreach (['rgpms_last_role', 'rgpms_logins'] as $key) {
    if ($key === 'rgpms_last_role') {
        $r = $_SESSION[$key] ?? null;
        if (in_array($r, ['admin', 'client', 'personnel'], true) && !empty($_SESSION['rgpms_logins'][$r])) { $viewerRole = $r; break; }
    } else {
        foreach (['client', 'admin', 'personnel'] as $r) {
            if (!empty($_SESSION['rgpms_logins'][$r])) { $viewerRole = $r; break 2; }
        }
    }
}
$createTarget = $viewerRole === 'admin' ? BASE_URL.'/admin/templates.php' : ($viewerRole === 'personnel' ? BASE_URL.'/personnel/dashboard.php' : BASE_URL.'/client/designs.php');
$createLabel = $viewerRole === 'admin' ? 'Manage company templates' : ($viewerRole === 'personnel' ? 'Return to workspace' : 'Create your own design');
page_header('Project templates','templates');
?>
<div class="rg-new-home">
<section class="rg-projects-hero rg-template-banner"><div class="container"><span class="rg-kick">PROJECT TEMPLATES</span><h1>Start with a concept.<br><em>Shape it around your vision.</em></h1><p>Browse house and building concepts, then customise the layout, style, finishes and special features to match what you want. Use these templates as a starting point for your own dream project.</p><a class="rg-primary" href="<?=e($createTarget)?>"><?=e($createLabel)?> <i class="bi bi-arrow-up-right"></i></a></div></section>
<section class="rg-home-section"><div class="container"><div class="rg-head"><div><span class="rg-kick">DESIGN STARTING POINTS</span><h2>Choose a template and make it yours.</h2></div><p>These templates help clients explain the kind of home or building they want. You can adapt a company template or create your own original project idea from scratch.</p></div><div class="rgt-grid">
<?php foreach($items as $t):?><article class="rgt-card" id="template-<?=e($t['id'])?>"><img loading="lazy" src="<?=e(rg_template_image_url($t['image']))?>" alt="<?=e($t['title'])?>"><div class="rgt-info"><span class="rgt-tag"><?=e($t['category'])?></span><h2><?=e($t['title'])?></h2><p><?=e($t['description'])?></p><div class="rgt-actions"><a href="<?= $viewerRole === 'admin' ? BASE_URL.'/admin/templates.php?edit='.urlencode($t['id']) : ($viewerRole === 'personnel' ? BASE_URL.'/personnel/dashboard.php' : BASE_URL.'/client/designs.php?from='.urlencode($t['id'])) ?>" class="rgt-link-primary"><?= $viewerRole === 'admin' ? 'Edit this template' : ($viewerRole === 'personnel' ? 'Return to workspace' : 'Customize this design') ?> <i class="bi bi-arrow-right"></i></a></div></div></article><?php endforeach;?></div></div></section>
<section class="rg-portal-banner"><div class="container rg-portal-inner"><div><span class="rg-kick">CREATE YOUR OWN IDEA</span><h2>Have something different in mind?</h2><p>Create a custom project template, describe your rooms, style, finishes and budget, then upload inspiration images so the team can understand your vision clearly.</p></div><a class="rg-primary" href="<?=e($createTarget)?>"><?=e($createLabel)?></a></div></section>
</div>
<?php page_footer(); ?>