<?php
/** Company template catalogue inside the authenticated client workspace. */
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/project_templates.php';
require_role('client');
$templates = array_values(array_filter(rg_templates_all(), static fn(array $t): bool => !empty($t['active'])));
page_header('Explore company templates', 'company-templates');
page_heading('Company templates', 'Browse the same published project templates available on the RGPMS website. Customize a concept without signing out.');
?>
<style>
.rg-company-template-intro{background:linear-gradient(115deg,#102a4c,#164478);color:#fff;border-radius:18px;padding:28px 32px;margin-bottom:28px}
.rg-company-template-intro h2{font-size:clamp(1.5rem,3vw,2.2rem);font-weight:780;color:#fff;margin:6px 0 12px}
.rg-company-template-intro p{color:#dbeafe;max-width:710px;line-height:1.7;margin-bottom:0}
.rg-company-template-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:22px}
.rg-company-template-card{overflow:hidden;border-radius:16px;background:#fff;border:1px solid #dfe7f0;box-shadow:0 12px 32px rgba(15,23,42,.05);display:flex;flex-direction:column}
.rg-company-template-card img{width:100%;height:210px;object-fit:cover;display:block;background:#e2e8f0}
.rg-company-template-card-body{padding:22px;display:flex;flex-direction:column;flex:1;gap:10px}
.rg-company-template-category{color:#2563eb;font-weight:800;font-size:.72rem;text-transform:uppercase;letter-spacing:.1em}
.rg-company-template-card h3{font-size:1.18rem;font-weight:800;line-height:1.3;margin:0;color:#10243f}
.rg-company-template-card p{color:#64748b;font-size:.91rem;line-height:1.65;flex:1;margin:0}
.rg-company-template-card .btn{margin-top:12px;align-self:flex-start}
.rg-company-template-footnote{font-size:.85rem;color:#64748b;margin:24px 0}
@media(max-width:1090px){.rg-company-template-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:670px){.rg-company-template-grid{grid-template-columns:1fr}.rg-company-template-intro{padding:24px}.rg-company-template-card img{height:225px}}
</style>
<section class="rg-company-template-intro">
  <div class="small fw-bold" style="color:#bfdbfe;letter-spacing:.12em">RGPMS / ARCHITECTURAL DESIGN COLLECTION</div>
  <h2>Choose a concept. Make it your own.</h2>
  <p>Select a company design as a starting point, then tell us the rooms, finishes, features and changes you want. You can also upload inspiration images when creating your project brief.</p>
  <a href="<?= e(BASE_URL) ?>/client/designs.php" class="btn btn-light mt-3 fw-semibold">Create my own design <i class="bi bi-arrow-right"></i></a>
</section>
<?php if (!$templates): ?>
  <div class="card border-0 shadow-sm"><div class="card-body p-4"><h3 class="h5">No published templates yet</h3><p class="text-muted">The company has not published templates. You can still create an original design for review.</p><a class="btn btn-primary" href="<?= e(BASE_URL) ?>/client/designs.php">Create a design</a></div></div>
<?php else: ?>
  <div class="rg-company-template-grid">
    <?php foreach ($templates as $template): ?>
      <article class="rg-company-template-card">
        <img loading="lazy" src="<?= e(rg_template_image_url((string)$template['image'])) ?>" alt="<?= e((string)$template['title']) ?>">
        <div class="rg-company-template-card-body">
          <span class="rg-company-template-category"><?= e((string)($template['category'] ?? 'Construction')) ?></span>
          <h3><?= e((string)$template['title']) ?></h3>
          <p><?= e((string)($template['description'] ?? '')) ?></p>
          <a class="btn btn-primary" href="<?= e(BASE_URL) ?>/client/designs.php?from=<?= rawurlencode((string)$template['id']) ?>">Customize this design <i class="bi bi-arrow-right"></i></a>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<p class="rg-company-template-footnote">Images are architectural references, not verified completed RGPMS projects. All customizations are subject to feasibility, approvals and quotation.</p>
<?php page_footer(); ?>
