<?php
/**
 * RGPMS role-based help centre.
 * Static instructional content; no database schema changes required.
 */
require_once __DIR__ . '/includes/layout.php';
require_login();
$viewer = current_user();
$role = in_array($viewer['role_name'] ?? '', ['admin','personnel','client'], true)
    ? $viewer['role_name'] : 'client';
$base = BASE_URL;

$guides = [
 'client' => [
   'heading' => 'Client help centre',
   'subtitle' => 'Plan your building, share your ideas and follow every update in one place.',
   'icon' => 'bi-house-heart',
   'home' => '/client/dashboard.php',
   'steps' => [
     ['Create or sign in', 'Create your client account, or sign in using your email and password. New clients can access their dashboard even without an assigned project.'],
     ['Explore templates', 'Browse company project templates for inspiration. You can view them while signed in and return to your dashboard.'],
     ['Create your design', 'Use the guided builder to describe your property, rooms, style, budget and timing. Upload inspiration photographs, then save a draft.'],
     ['Submit for review', 'Open the saved design and select “Send to project manager”. You will receive a confirmation notification.'],
     ['Read feedback', 'Open your design or Notifications to see the reviewer’s decision and comments. If changes are requested, revise your design and resubmit.']
   ],
   'sections' => [
     ['Your dashboard','bi-speedometer2', 'Your dashboard shows the projects and updates available to your account. It is normal to see “no active projects” until RGPMS assigns you one.', [['Open my dashboard','/client/dashboard.php']]],
     ['Company templates','bi-building', 'Browse example house and building concepts without signing out. Choose a template and customise it with your own requirements. Sample photographs are inspiration, not proof of completed RG projects.', [['Browse company templates','/templates.php']]],
     ['Build your project idea','bi-pencil-square', 'In My Designs, choose a title and category. Work through the five sections: Your vision; Land and location; Rooms and layout; Style and inspiration; Budget and timing. Upload JPG, PNG or WEBP images (subject to the form limits). Use Save draft if you are not finished.', [['Open my designs','/client/designs.php']]],
     ['Submit and track feedback','bi-chat-square-text', 'After saving, reopen your design and click Send to project manager. The status moves to submitted or under review. A reviewer may approve it, decline it with a reason, or request changes. You can read feedback and resubmit a revised design where available. Approval of a concept is not a building-plan approval or construction contract.', [['View my designs','/client/designs.php'],['Notifications','/notifications.php']]],
     ['Active projects, requests and documents','bi-folder-check', 'Once a project is assigned to you, open it from your dashboard to review available progress information, quotations and invoices. Use My Requests to ask questions or request changes. Only your own assigned information should be visible.', [['Dashboard','/client/dashboard.php'],['My requests','/client/requests.php']]],
     ['Profile and password','bi-shield-lock', 'Use your profile to check account details and change your password. Password changes require your current password; no OTP is needed.', [['My profile','/profile.php'],['Change password','/password_change.php']]]
   ]
 ],
 'admin' => [
   'heading' => 'Administrator help centre',
   'subtitle' => 'Manage construction projects, website content, customer requests and your team.',
   'icon' => 'bi-shield-check',
   'home' => '/admin/dashboard.php',
   'steps' => [
     ['Review the overview', 'Start from Dashboard to see key activity, recent submissions and current work.'],
     ['Set up clients and staff', 'Create client and personnel accounts. Assign project access only when needed.'],
     ['Manage public content', 'Update the portfolio, company templates and homepage gallery. Publish genuine completed-project images only when verified.'],
     ['Review client designs', 'Open Design Reviews, assign a project manager/reviewer, read the requirements and images, then publish a decision with comments.'],
     ['Manage delivery', 'Create internal projects, update progress and manage quotations, invoices, materials and relevant reports.']
   ],
   'sections' => [
     ['Dashboard and navigation','bi-grid-1x2', 'The dashboard is your overview. Use the sidebar sections to reach Projects, Clients, Personnel, Website Content and Business Operations. Public pages can be opened while remaining signed in.', [['Open dashboard','/admin/dashboard.php']]],
     ['Client and personnel accounts','bi-people', 'Create users in Clients and Personnel. A newly registered client may have no assigned project; that is expected. Review details carefully before giving access to confidential project information.', [['Clients','/admin/clients.php'],['Personnel','/admin/personnel.php']]],
     ['Construction project records','bi-kanban', 'Use Projects for actual internal projects, milestones, budgets and progress. These are separate from public portfolio cards and early-stage client design concepts.', [['Manage projects','/admin/projects.php']]],
     ['Public portfolio, gallery and company templates','bi-images', 'Use Portfolio to manage public project entries, Gallery to manage homepage photos, and Project Templates to maintain design inspiration. Avoid labeling third-party reference photographs as completed company work.', [['Portfolio','/admin/portfolio.php'],['Homepage gallery','/admin/gallery_manage.php'],['Company templates','/admin/templates.php']]],
     ['Design submission review','bi-clipboard-check', 'In Design Reviews, open a submission and assign a reviewer. Approve, decline or request revision as appropriate. Record clear reasons for a decline or revision request. Clients see feedback and receive an in-app notification when it is published. A design approval does not create a project automatically.', [['Review client designs','/admin/client_designs.php']]],
     ['Enquiries and client requests','bi-inbox', 'Review Contact Us enquiries and authenticated client requests. Follow up with the client and keep records of decisions. Website enquiries and active-project requests are different channels.', [['Website enquiries','/admin/enquiries.php'],['Client requests','/admin/client_requests.php']]],
     ['Quotations, invoices and materials','bi-receipt', 'Create and review quotations, manage invoices and track materials against actual projects. Verify amounts and client details before sharing official financial documents.', [['Quotations','/admin/quotations.php'],['Invoices','/admin/invoices.php'],['Materials','/admin/materials.php']]],
     ['Account security','bi-shield-lock', 'Keep admin credentials private. Changing your own password requires the current password, not OTP. Never share accounts with clients or personnel.', [['Profile','/profile.php'],['Change password','/password_change.php']]]
   ]
 ],
 'personnel' => [
   'heading' => 'Personnel help centre',
   'subtitle' => 'Stay on top of assigned construction projects and client design reviews.',
   'icon' => 'bi-person-workspace',
   'home' => '/personnel/dashboard.php',
   'steps' => [
     ['Sign in', 'Use your personnel account details to access the team workspace.'],
     ['Review assignments', 'Open your dashboard and assigned projects to see current responsibilities.'],
     ['Check design reviews', 'Open Design Reviews to view client design briefs assigned to you.'],
     ['Submit internal feedback', 'Review the client brief and images. Send observations and recommendations to the project manager/admin; only they publish the final client decision.'],
     ['Keep project records current', 'Update the project information you are authorised to manage and communicate important issues to the administrator.']
   ],
   'sections' => [
     ['Dashboard and assigned projects','bi-kanban', 'Your dashboard provides access to your assigned work. You should only see projects you are authorised to work on.', [['My dashboard','/personnel/dashboard.php']]],
     ['Review client design briefs','bi-clipboard-check', 'Open your assigned design brief, review the site information, room requirements, proposed budget and uploaded images. Submit internal observations and recommendations to the project manager/admin. Do not issue a final client-facing decision.', [['Assigned design reviews','/personnel/design_reviews.php']]],
     ['Communicating decisions','bi-chat-left-text', 'Your comments are sent internally to the administrator or project manager. Only the authorised manager publishes a final decision or revision request to the client. Review notifications appear in RGPMS.', [['Notifications','/notifications.php']]],
     ['Profile and account safety','bi-shield-lock', 'Keep your password private and use the profile settings to maintain your details. No OTP is required for a normal password change.', [['My profile','/profile.php'],['Change password','/password_change.php']]]
   ]
 ]
];
$guide = $guides[$role];
page_header('User guide', 'guide');
?>
<style>
.rg-help{--ink:#15263d;--muted:#64748b;--line:#e2e8f0;--blue:#2563eb;color:var(--ink);max-width:1240px;margin:auto}
.rg-help-hero{background:linear-gradient(125deg,#0e203b 0%,#123b70 100%);padding:35px 38px;border-radius:20px;color:#fff;display:flex;align-items:center;justify-content:space-between;gap:25px;margin-bottom:24px}
.rg-help-hero .eyebrow{letter-spacing:.15em;font-size:.73rem;text-transform:uppercase;color:#bfdbfe;font-weight:750}.rg-help-hero h1{font-size:clamp(1.7rem,3vw,2.5rem);font-weight:800;margin:10px 0;color:#fff}.rg-help-hero p{color:#dce8fa;line-height:1.7;max-width:660px;margin:0}
.rg-help-hero .hero-link{white-space:nowrap;display:inline-flex;align-items:center;gap:10px;background:#fff;color:#123b70;border-radius:10px;padding:12px 16px;text-decoration:none;font-weight:750}
.rg-help-panel{border:1px solid var(--line);background:#fff;border-radius:16px;padding:25px;margin-bottom:22px;box-shadow:0 8px 28px rgba(15,23,42,.035)}
.rg-help-title{font-size:1.35rem;font-weight:800;margin:0 0 9px}.rg-help-lead{color:var(--muted);line-height:1.7;margin-bottom:22px}
.rg-help-steps{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:12px}.rg-help-step{background:#f7faff;border:1px solid #e0eafa;padding:16px;border-radius:12px}.rg-help-number{display:inline-flex;background:#e1edff;color:#1d4ed8;border-radius:8px;font-weight:800;padding:7px 11px;margin-bottom:13px}.rg-help-step strong{display:block;font-size:.92rem;margin-bottom:8px}.rg-help-step p{font-size:.83rem;color:var(--muted);line-height:1.6;margin:0}
.rg-help-layout{display:grid;grid-template-columns:230px minmax(0,1fr);gap:22px;align-items:start}.rg-help-toc{position:sticky;top:80px;padding:17px}.rg-help-toc .toc-head{font-size:.73rem;letter-spacing:.12em;font-weight:800;color:var(--muted);text-transform:uppercase;margin:0 0 10px}.rg-help-toc a{display:block;color:#42526a;font-size:.86rem;text-decoration:none;padding:10px;border-radius:8px;line-height:1.4}.rg-help-toc a:hover,.rg-help-toc a:focus{background:#eff6ff;color:#1d4ed8}
.rg-help-topic{scroll-margin-top:95px}.rg-help-topic-head{display:flex;align-items:center;gap:13px;margin-bottom:15px}.rg-help-topic-head .bi{font-size:1.2rem;color:#2563eb;background:#eff6ff;border-radius:10px;padding:12px}.rg-help-topic-head h3{font-size:1.12rem;font-weight:800;margin:0}.rg-help-topic p{color:#53647a;line-height:1.75;margin:0 0 15px}.rg-help-links{display:flex;flex-wrap:wrap;gap:9px}.rg-help-links a{display:inline-flex;align-items:center;gap:7px;text-decoration:none;color:#1d4ed8;font-size:.87rem;font-weight:750;border:1px solid #cddfff;border-radius:9px;padding:10px 12px}.rg-help-links a:hover{background:#eff6ff}
.rg-help-faq details{border-top:1px solid var(--line);padding:15px 0}.rg-help-faq summary{cursor:pointer;font-weight:750}.rg-help-faq details p{color:var(--muted);line-height:1.7;margin:12px 0 2px}.rg-help-support{background:#eef5ff;border-radius:14px;padding:22px;display:flex;gap:15px;align-items:center;justify-content:space-between}.rg-help-support p{margin:5px 0 0;color:var(--muted)}.rg-help-support a{background:#2563eb;color:#fff;padding:11px 15px;border-radius:9px;text-decoration:none;font-weight:750;white-space:nowrap}
@media(max-width:1100px){.rg-help-steps{grid-template-columns:repeat(3,1fr)}}@media(max-width:850px){.rg-help-layout{grid-template-columns:1fr}.rg-help-toc{position:static}.rg-help-toc nav{display:flex;gap:6px;flex-wrap:wrap}.rg-help-toc a{border:1px solid var(--line)}}@media(max-width:600px){.rg-help-hero{padding:25px 21px;display:block}.rg-help-hero .hero-link{margin-top:20px}.rg-help-panel{padding:20px}.rg-help-steps{grid-template-columns:1fr}.rg-help-support{display:block}.rg-help-support a{display:inline-block;margin-top:16px}}
</style>
<div class="rg-help">
 <header class="rg-help-hero"><div><div class="eyebrow"><i class="bi bi-book-half me-2"></i>RG PMS · USER GUIDE</div><h1><?= e($guide['heading']) ?></h1><p><?= e($guide['subtitle']) ?></p></div><a class="hero-link" href="<?= e($base.$guide['home']) ?>"><i class="bi bi-arrow-left"></i> Back to dashboard</a></header>
 <section class="rg-help-panel" aria-labelledby="help-start-title"><h2 class="rg-help-title" id="help-start-title">Get started in five steps</h2><p class="rg-help-lead">Follow this short checklist to get comfortable with your workspace.</p><div class="rg-help-steps"><?php foreach($guide['steps'] as $i=>$step): ?><article class="rg-help-step"><span class="rg-help-number"><?= str_pad((string)($i+1),2,'0',STR_PAD_LEFT) ?></span><strong><?= e($step[0]) ?></strong><p><?= e($step[1]) ?></p></article><?php endforeach; ?></div></section>
 <div class="rg-help-layout"><aside class="rg-help-panel rg-help-toc"><h2 class="toc-head">On this page</h2><nav aria-label="Guide sections"><?php foreach($guide['sections'] as $i=>$topic):?><a href="#topic-<?= (int)$i ?>"><i class="bi <?= e($topic[1]) ?> me-2"></i><?= e($topic[0]) ?></a><?php endforeach; ?><a href="#help-questions"><i class="bi bi-question-circle me-2"></i>Common questions</a></nav></aside>
 <div><?php foreach($guide['sections'] as $i=>$topic):?><section class="rg-help-panel rg-help-topic" id="topic-<?= (int)$i ?>"><div class="rg-help-topic-head"><i class="bi <?= e($topic[1]) ?>" aria-hidden="true"></i><h3><?= e($topic[0]) ?></h3></div><p><?= e($topic[2]) ?></p><div class="rg-help-links"><?php foreach($topic[3] as $link):?><a href="<?=e($base.$link[1].(in_array($link[1], ['/profile.php','/notifications.php','/password_change.php'], true) ? '?portal='.rawurlencode($role) : ''))?>"><?=e($link[0])?><i class="bi bi-arrow-up-right"></i></a><?php endforeach;?></div></section><?php endforeach;?>
 <section class="rg-help-panel rg-help-faq" id="help-questions"><h2 class="rg-help-title">Common questions</h2>
 <?php
 $faqs = [
   'client' => [
     ['Can I create a design before having an active project?', 'Yes. Open My Designs to create an original design or adapt a company template. Save it as a draft, then submit it when ready.'],
     ['How do I customize a company project template?', 'Open company templates from My Designs, choose a design and select Customize. Compare its reference and original specifications with your preferred rooms, layout, finishes and budget.'],
     ['How will I know my design has been received?', 'After submission, you can view its status in My Designs. A confirmation appears in your RGPMS notifications.'],
     ['Where can I see feedback on my design?', 'Open My Designs and select the submitted design, or view All Notifications. Only feedback published by the administrator/project manager appears in your client review history.'],
     ['What if the project manager asks me to redo my design?', 'Read the reason for the revision request, edit your design and save or resubmit it for another review.'],
     ['What happens when my design is approved?', 'When the approved-design project conversion is enabled, RGPMS creates a linked project at the planning stage. The project manager must still confirm quotation, contracts, technical plans and approvals before construction begins.'],
     ['How do I update my password or profile?', 'Open My Profile to review your details, or Change Password to set a new password using your current one. OTP is not required.'],
   ],
   'personnel' => [
     ['Where do I find designs assigned to me?', 'Open Design Reviews in your personnel workspace. Only briefs assigned to you should be available.'],
     ['Can I approve or decline a client design?', 'No. Personnel provide internal observations and recommendations. The administrator/project manager makes and publishes the official decision.'],
     ['Who can read my design review comments?', 'Your internal feedback is for the administrator/project manager. Clients receive only the manager’s published feedback and decisions.'],
     ['What information should I include in my review?', 'Comment on the site, room layout, materials, technical feasibility and missing requirements. Keep comments specific and actionable.'],
     ['How can I see my assigned construction projects?', 'Open your personnel dashboard and select the relevant project to view the information you have permission to access.'],
     ['What should I do if an assigned brief is missing?', 'Check the Design Reviews list and contact the administrator to confirm that the brief has been assigned to your account.'],
   ],
   'admin' => [
     ['How do I review a client-submitted design?', 'Open Design Reviews, select the submission, examine its brief and inspiration images, and assign personnel for internal recommendations when needed.'],
     ['Can personnel send feedback directly to clients?', 'No. Personnel feedback is internal. The administrator/project manager controls the official decision and the comments published to the client.'],
     ['What review decisions are available?', 'You can approve, decline, request revisions or continue the review. Give a clear reason when declining a design or requesting changes.'],
     ['Does approving a design create a project?', 'With the approved-design conversion upgrade installed, approving a design creates one linked project at Not yet commenced. This is not permission to begin construction.'],
     ['Where can I manage company templates and their references?', 'Open Project Templates to create and edit company concepts, specifications, images and stable template reference codes used in client comparisons.'],
     ['How do I edit the About Us page and public portfolio?', 'Use Edit About Us, Portfolio and Homepage Gallery in the administrator workspace. Verify any claimed completed-project images before publication.'],
     ['Where can I review website enquiries?', 'Open Enquiries in the admin workspace. If contact submissions fail, check the database migration, PHP error logs and application permissions.'],
     ['Can I remove an incorrect project or client?', 'Administrative delete actions may be available, but archive real business records where possible to preserve project history, financial documents and audit evidence.'],
   ],
 ];
 foreach ($faqs[$role] as [$question, $answer]): ?>
 <details><summary><?=e($question)?></summary><p><?=e($answer)?></p></details>
 <?php endforeach; ?>
 </section>
 <section class="rg-help-support"><div><strong>Still need assistance?</strong><p>Contact RGPMS for help with your account, design or project.</p></div><a href="<?=e($base)?>/contact.php"><i class="bi bi-envelope me-2"></i>Contact the team</a></section>
 </div></div>
</div>
<?php page_footer(); ?>
