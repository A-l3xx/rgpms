<?php
/**
 * Admin - Project Manager / Administrator dashboard.
 * Projects grouped by status + pending approvals + company-wide material stock.
 */
require_once __DIR__ . '/../includes/layout.php';
require_role('admin');
$user = current_user();

$pdo = db();

// All projects with client + progress
$projects = $pdo->query(
    'SELECT p.*, c.company_name, c.contact_person
     FROM projects p JOIN clients c ON c.id = p.client_id
     ORDER BY p.created_at DESC'
)->fetchAll();

// Build the 4 dashboard groups (unchanged layout).
// effective_project_status() returns canonical keys; translate them here.
$groups = [
    'not_yet_commenced' => [],
    'in_progress'       => [],
    'delayed'           => [],
    'completed'         => [],
];

foreach ($projects as $p) {
    $canonical = effective_project_status($p);

    // Map canonical → dashboard bucket
    $bucket = match ($canonical) {
        'not_yet_commenced' => 'not_yet_commenced',
        'delayed'           => 'delayed',
        'completed'         => 'completed',
        'cancelled'         => null,           // hide cancelled from dash
        default             => 'in_progress',  // active, on_hold
    };

    if ($bucket !== null) {
        $groups[$bucket][] = $p;
    }
}

// Company-wide material stock
$stock = $pdo->query('SELECT * FROM materials ORDER BY name')->fetchAll();
$lowStock = array_filter($stock, fn($m) => (float)($m['stock_quantity'] ?? 0) <= 10);

// Pending approvals
$pendingPhotos   = (int)$pdo->query('SELECT COUNT(*) FROM project_photos WHERE status = "pending"')->fetchColumn();
$pendingRequests = (int)$pdo->query('SELECT COUNT(*) FROM material_requests WHERE status = "pending"')->fetchColumn();
$openIssues = (int)$pdo->query('SELECT COUNT(*) FROM project_issues WHERE status IN ("open","under_review","escalated")')->fetchColumn();
$quotationResponses = $pdo->query(
    'SELECT q.id, q.quotation_number, q.status, p.name AS project_name, q.client_response_at, q.valid_until
     FROM quotations q JOIN projects p ON p.id = q.project_id
     WHERE q.status IN ("approved", "re_evaluation") AND q.client_response_at IS NOT NULL
     ORDER BY q.client_response_at DESC LIMIT 5'
)->fetchAll();

// Totals
$totalBudget = array_sum(array_column($projects, 'budget'));

page_header('Dashboard', 'dashboard');
?>
<style>
/* Dashboard KPI icons: self-contained SVGs, no icon-font dependency. */
.rg-stat-icon { width: 48px; height: 48px; min-width: 48px; display: inline-flex; align-items: center; justify-content: center; border-radius: 12px; }
.rg-stat-icon--primary { color: #2563eb; background: #eff6ff; }
.rg-stat-icon--success { color: #15803d; background: #f0fdf4; }
.rg-stat-icon--danger { color: #dc2626; background: #fef2f2; }
.rg-stat-icon--warning { color: #a16207; background: #fefce8; }
.rg-stat-svg { display: block; flex: none; }
@media(max-width: 575px) { .rg-stat-icon { width: 42px; height: 42px; min-width: 42px; } .rg-stat-svg { width: 23px; height: 23px; } }
</style>
<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="card stat-tile shadow-sm h-100"><div class="card-body d-flex align-items-center gap-3">
      <div class="rg-stat-icon rg-stat-icon--primary"><svg class="rg-stat-svg" viewBox="0 0 24 24" width="25" height="25" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16M15 4v16M5.5 8h1M11.5 12h1M17.5 8h1"/></svg></div>
      <div><div class="value"><?= count($projects) ?></div><div class="label">Total projects</div></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-tile shadow-sm h-100"><div class="card-body d-flex align-items-center gap-3">
      <div class="rg-stat-icon rg-stat-icon--success"><svg class="rg-stat-svg" viewBox="0 0 24 24" width="25" height="25" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 17l6-6 4 4 8-8"/><path d="M15 7h6v6"/></svg></div>
      <div><div class="value"><?= count($groups['in_progress']) ?></div><div class="label">In progress</div></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-tile shadow-sm h-100"><div class="card-body d-flex align-items-center gap-3">
      <div class="rg-stat-icon rg-stat-icon--danger"><svg class="rg-stat-svg" viewBox="0 0 24 24" width="25" height="25" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.3 3.9 2 18.3A1.8 1.8 0 0 0 3.6 21h16.8a1.8 1.8 0 0 0 1.6-2.7L13.7 3.9a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4M12 17h.01"/></svg></div>
      <div><div class="value"><?= count($groups['delayed']) ?></div><div class="label">Delayed</div></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-tile shadow-sm h-100"><div class="card-body d-flex align-items-center gap-3">
      <div class="rg-stat-icon rg-stat-icon--warning"><svg class="rg-stat-svg" viewBox="0 0 24 24" width="25" height="25" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="15" rx="2"/><path d="M3 9h18M16 14h2"/></svg></div>
      <div><div class="value small"><?= money($totalBudget) ?></div><div class="label">Total budget</div></div>
    </div></div>
  </div>
</div>

<?php if ($pendingPhotos || $pendingRequests || $openIssues): ?>
<div class="alert alert-warning d-flex flex-wrap align-items-center gap-3 shadow-sm rounded-4">
  <i class="bi bi-bell fs-4"></i>
  <div class="fw-semibold">Items awaiting your approval:</div>
  <?php if ($pendingPhotos): ?><a class="btn btn-sm btn-outline-warning" href="<?= BASE_URL ?>/admin/photos.php"><i class="bi bi-camera me-1"></i><?= $pendingPhotos ?> progress photo(s)</a><?php endif; ?>
  <?php if ($pendingRequests): ?><a class="btn btn-sm btn-outline-warning" href="<?= BASE_URL ?>/admin/material_requests.php"><i class="bi bi-box-seam me-1"></i><?= $pendingRequests ?> material request(s)</a><?php endif; ?>
  <?php if ($openIssues): ?><a class="btn btn-sm btn-outline-danger" href="#open-project-issues"><i class="bi bi-exclamation-triangle me-1"></i><?= $openIssues ?> open project issue(s)</a><?php endif; ?>
</div>
<?php endif; ?>

<?php
$dashboardIssues = $pdo->query('SELECT pi.title, pi.severity, pi.status, pi.project_id, p.name AS project_name FROM project_issues pi JOIN projects p ON p.id = pi.project_id WHERE pi.status IN ("open","under_review","escalated") ORDER BY pi.created_at DESC LIMIT 6')->fetchAll();
$recentSiteReports = $pdo->query('SELECT sr.project_id, sr.report_date, sr.period, sr.completed_work, p.name AS project_name, u.full_name AS reporter FROM site_reports sr JOIN projects p ON p.id = sr.project_id LEFT JOIN users u ON u.id = sr.reported_by ORDER BY sr.created_at DESC LIMIT 5')->fetchAll();
?>
<style>
/* Follow the dashboard's existing rounded cards, Bootstrap spacing and typography. */
.rg-review-card .card-header { min-height: 62px; }
.rg-review-row { padding: .85rem 1.15rem; border-bottom: 1px solid var(--bs-border-color, #e5e7eb); }
.rg-review-row:last-child { border-bottom: 0; }
.rg-review-title { font-size: .92rem; font-weight: 600; line-height: 1.35; overflow-wrap: anywhere; }
.rg-review-meta { font-size: .79rem; color: #64748b; margin-top: .2rem; overflow-wrap: anywhere; }
.rg-review-summary { font-size: .8rem; color: #64748b; line-height: 1.4; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; overflow-wrap: anywhere; }
.rg-review-action { white-space: nowrap; }
@media (max-width: 575px) { .rg-review-row { padding: .85rem .9rem; } .rg-review-action { width: 100%; margin-top: .5rem; } }
</style>
<div class="row g-4 mb-4">
  <div class="col-lg-6" id="open-project-issues">
    <section class="card border-0 shadow-sm rounded-4 h-100 rg-review-card" aria-labelledby="rg-issues-heading">
      <div class="card-header bg-white rounded-top-4 d-flex justify-content-between align-items-center gap-2 py-3">
        <h6 class="mb-0 fw-semibold" id="rg-issues-heading"><i class="bi bi-exclamation-triangle text-danger me-2"></i>Open project issues <span class="badge text-bg-danger ms-1"><?= $openIssues ?></span></h6>
        <span class="small text-muted">Needs attention</span>
      </div>
      <div class="card-body p-0">
        <?php if (!$dashboardIssues): ?><p class="text-muted small p-3 mb-0">No unresolved project issues.</p><?php endif; ?>
        <?php foreach ($dashboardIssues as $issue): ?>
        <div class="rg-review-row d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div class="flex-grow-1" style="min-width:0">
            <div class="rg-review-title"><?= e($issue['title']) ?></div>
            <div class="rg-review-meta"><?= e($issue['project_name']) ?> · <span class="badge <?= $issue['status'] === 'escalated' ? 'text-bg-danger' : ($issue['status'] === 'under_review' ? 'text-bg-warning' : 'text-bg-light border') ?>"><?= e(ucwords(str_replace('_', ' ', $issue['status']))) ?></span></div>
          </div>
          <a class="btn btn-sm btn-outline-primary rg-review-action" href="<?= BASE_URL ?>/admin/project_controls.php?id=<?= (int)$issue['project_id'] ?>&amp;tab=issues" aria-label="Review issue: <?= e($issue['title']) ?>">Review issue <i class="bi bi-arrow-right ms-1"></i></a>
        </div>
        <?php endforeach; ?>
      </div>
    </section>
  </div>
  <div class="col-lg-6" id="recent-site-reports">
    <section class="card border-0 shadow-sm rounded-4 h-100 rg-review-card" aria-labelledby="rg-reports-heading">
      <div class="card-header bg-white rounded-top-4 d-flex justify-content-between align-items-center gap-2 py-3">
        <h6 class="mb-0 fw-semibold" id="rg-reports-heading"><i class="bi bi-journal-text text-primary me-2"></i>Recent personnel site reports</h6>
        <span class="badge text-bg-light border"><?= count($recentSiteReports) ?> recent</span>
      </div>
      <div class="card-body p-0">
        <?php if (!$recentSiteReports): ?><p class="text-muted small p-3 mb-0">No submitted site reports yet.</p><?php endif; ?>
        <?php foreach ($recentSiteReports as $report): ?>
        <div class="rg-review-row d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div class="flex-grow-1" style="min-width:0">
            <div class="rg-review-title"><?= e($report['project_name']) ?></div>
            <div class="rg-review-meta"><?= nice_date($report['report_date']) ?> · <?= e($report['reporter'] ?: 'Unknown reporter') ?> · <?= e(ucfirst($report['period'])) ?></div>
            <div class="rg-review-summary mt-1"><?= e($report['completed_work']) ?></div>
          </div>
          <a class="btn btn-sm btn-outline-primary rg-review-action" href="<?= BASE_URL ?>/admin/project_view.php?id=<?= (int)$report['project_id'] ?>&amp;tab=reports" aria-label="View site reports for <?= e($report['project_name']) ?>">View report <i class="bi bi-arrow-right ms-1"></i></a>
        </div>
        <?php endforeach; ?>
      </div>
    </section>
  </div>
</div>
<div class="row g-4">
  <div class="col-lg-8">
    <?php
    $groupMeta = [
        'not_yet_commenced' => ['Not yet commenced', 'secondary', 'bi-hourglass-split'],
        'in_progress'       => ['In progress',       'primary',   'bi-play-circle'],
        'delayed'           => ['Delayed',           'danger',    'bi-exclamation-octagon'],
        'completed'         => ['Completed',         'success',   'bi-check-circle'],
    ];
    foreach ($groupMeta as $key => [$gLabel, $gColor, $gIcon]):
        $items = $groups[$key];
    ?>
    <div class="card border-0 shadow-sm rounded-4 mb-4">
      <div class="card-header bg-white rounded-top-4 d-flex align-items-center justify-content-between py-3">
        <h6 class="mb-0 fw-semibold"><i class="bi <?= $gIcon ?> text-<?= $gColor ?> me-2"></i><?= $gLabel ?>
          <span class="badge text-bg-<?= $gColor ?> ms-1"><?= count($items) ?></span></h6>
        <a class="small text-decoration-none" href="<?= BASE_URL ?>/admin/projects.php?status=<?= $key ?>">View all</a>
      </div>
      <div class="card-body">
        <?php if (!$items): ?>
          <p class="text-muted small mb-0">No projects in this group.</p>
        <?php endif; ?>
        <?php foreach ($items as $p): ?>
          <div class="d-flex flex-wrap align-items-center gap-3 py-2 border-bottom">
            <div class="flex-grow-1" style="min-width:220px">
              <div class="fw-semibold"><a class="text-decoration-none" href="<?= BASE_URL ?>/admin/project_view.php?id=<?= $p['id'] ?>"><?= e($p['name']) ?></a></div>
              <div class="small mt-1"><a class="text-decoration-none text-muted" href="<?= BASE_URL ?>/admin/project_controls.php?id=<?= $p['id'] ?>"><i class="bi bi-clipboard-data me-1"></i>Project controls</a></div>
              <div class="small text-muted"><?= e($p['company_name']) ?> · <?= e($p['build_type'] ?? '-') ?></div>
            </div>
            <div class="text-end" style="min-width:150px">
              <div class="d-flex align-items-center gap-2">
                <div class="progress flex-grow-1" style="min-width:80px"><div class="progress-bar <?= (float)$p['progress_percent'] == 100 ? 'bg-success' : 'bg-warning' ?>" style="width:<?= (float)$p['progress_percent'] ?>%"></div></div>
                <span class="small fw-semibold"><?= (float)$p['progress_percent'] ?>%</span>
              </div>
              <div class="small text-muted mt-1">Deadline: <?= nice_date($p['target_deadline']) ?></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <div class="col-lg-4">
    <div class="card border-0 shadow-sm rounded-4 mb-4">
      <div class="card-header bg-white rounded-top-4 py-3">
        <h6 class="mb-0 fw-semibold"><i class="bi bi-check2-square text-warning me-2"></i>Quotation responses</h6>
      </div>
      <div class="card-body p-0">
        <ul class="list-group list-group-flush">
          <?php if (!$quotationResponses): ?><li class="list-group-item text-muted small">No client responses yet.</li><?php endif; ?>
          <?php foreach ($quotationResponses as $q): ?>
            <li class="list-group-item d-flex justify-content-between align-items-center">
              <div class="small">
                <a class="text-decoration-none" href="<?= BASE_URL ?>/admin/quotation_view.php?id=<?= $q['id'] ?>"><?= e($q['quotation_number']) ?></a>
                <div class="text-muted"><?= e($q['project_name']) ?></div>
              </div>
              <?= quotation_status_badge(effective_quotation_status($q)) ?>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>

    <div class="card border-0 shadow-sm rounded-4">
      <div class="card-header bg-white rounded-top-4 py-3 d-flex justify-content-between align-items-center">
        <h6 class="mb-0 fw-semibold"><i class="bi bi-box-seam text-warning me-2"></i>Material stock</h6>
        <a class="small text-decoration-none" href="<?= BASE_URL ?>/admin/materials.php">Manage</a>
      </div>
      <div class="card-body p-0">
        <ul class="list-group list-group-flush">
          <?php if (!$stock): ?><li class="list-group-item text-muted small">No materials recorded.</li><?php endif; ?>
          <?php foreach ($stock as $m): ?>
            <li class="list-group-item d-flex justify-content-between align-items-center py-2">
              <span class="small"><?= e($m['name']) ?></span>
              <span class="<?= (float)($m['stock_quantity'] ?? 0) <= 10 ? 'text-danger fw-semibold' : '' ?> small">
                <?= (float)($m['stock_quantity'] ?? 0) ?> <?= e($m['unit'] ?? '') ?>
              </span>
            </li>
          <?php endforeach; ?>
          <?php if ($lowStock): ?>
            <li class="list-group-item small text-danger bg-danger-subtle"><i class="bi bi-exclamation-triangle me-1"></i>Low stock: <?= implode(', ', array_map(fn($m) => $m['name'], $lowStock)) ?></li>
          <?php endif; ?>
        </ul>
      </div>
    </div>
  </div>
</div>
<?php page_footer(); ?>