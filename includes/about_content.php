<?php
/** Public About Us content shared by the website and protected admin editor. */
function rg_about_defaults(): array {
    return [
        'hero_eyebrow' => 'ABOUT RGPMS',
        'hero_heading' => 'Built on trust.',
        'hero_accent' => 'Focused on quality.',
        'hero_description' => 'We work with clients to plan and deliver residential, commercial and civil construction projects through transparent communication, careful coordination and attention to detail.',
        'section_eyebrow' => 'WHO WE ARE',
        'section_heading' => 'Construction built around the client.',
        'section_description' => 'RGPMS is focused on practical construction solutions and meaningful client involvement at every stage, from initial discussions through handover.',
        'feature_1_title' => 'Our approach',
        'feature_1_description' => 'Define the project scope, understand expectations and coordinate each stage with care.',
        'feature_2_title' => 'Communication',
        'feature_2_description' => 'Keep clients informed of project status, quotations and requests through the project portal.',
        'feature_3_title' => 'Accountability',
        'feature_3_description' => 'Emphasise documented work, careful handover and transparent decision-making.',
        'feature_4_title' => 'Project diversity',
        'feature_4_description' => 'Residential builds, property improvements, commercial premises and civil works.',
        'promise_heading' => 'We listen before we build.',
        'promise_description' => 'Tell us your requirements, preferred finishes and plans. Our project process supports clarification and client feedback throughout the build.',
        'closing_heading' => "Let's bring your vision to life.",
        'banner_image' => '',
    ];
}

function rg_about_path(): string {
    return __DIR__ . '/../storage/about_content.json';
}

function rg_about_content(): array {
    $defaults = rg_about_defaults();
    $raw = @file_get_contents(rg_about_path());
    $saved = $raw !== false ? json_decode($raw, true) : null;
    if (!is_array($saved)) return $defaults;
    foreach ($defaults as $key => $fallback) {
        if (isset($saved[$key]) && is_string($saved[$key])) {
            $defaults[$key] = $saved[$key];
        }
    }
    // Only accept our own uploaded-image filenames to avoid CSS injection.
    if (!preg_match('~^uploads/gallery/about_[a-f0-9]{24}\.(?:jpg|png|webp)$~', $defaults['banner_image'])) {
        $defaults['banner_image'] = '';
    }
    return $defaults;
}
