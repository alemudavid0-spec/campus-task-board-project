<?php
declare(strict_types=1);

/**
 * Role-specific swipeable photo carousel banners.
 * 100% offline: local photos in assets/img/ with inline SVG gradient fallbacks.
 * Behaviour (swipe, drag, arrows, dots, auto-slide) lives in assets/site.js.
 */

/**
 * @return array{role:string,label:string,eyebrow:string,slides:array<int,array{file:string,title:string,text:string}>}|null
 */
function role_carousel_config(string $role): ?array
{
    static $configs = [
        'student' => [
            'role' => 'student',
            'label' => 'Student highlights',
            'eyebrow' => 'Student life',
            'slides' => [
                [
                    'file' => 'student-1.jpg',
                    'title' => 'Collaborate & Grow at Wachemo University',
                    'text' => 'Discover paid micro-tasks from departments and clubs.',
                ],
                [
                    'file' => 'student-2.jpg',
                    'title' => 'Turn Campus Skills into Real Income',
                    'text' => 'Earn in ETB while building your verified portfolio.',
                ],
                [
                    'file' => 'student-3.jpg',
                    'title' => 'Connect Across Campus',
                    'text' => 'Flexible remote and on-campus opportunities tailored to your schedule.',
                ],
            ],
        ],
        'provider' => [
            'role' => 'provider',
            'label' => 'Provider highlights',
            'eyebrow' => 'For providers',
            'slides' => [
                [
                    'file' => 'provider-1.jpg',
                    'title' => 'Post Micro-Tasks in Minutes',
                    'text' => 'Connect with talented Wachemo University students.',
                ],
                [
                    'file' => 'provider-2.jpg',
                    'title' => 'Review Pitches & Track Progress',
                    'text' => 'Manage campus and Hossana local projects effortlessly.',
                ],
                [
                    'file' => 'provider-3.jpg',
                    'title' => 'Verify Deliverables & Rate Work',
                    'text' => 'Approve completed tasks and issue verified student reviews.',
                ],
            ],
        ],
        'admin' => [
            'role' => 'admin',
            'label' => 'Moderation and campus highlights',
            'eyebrow' => 'Admin & moderation',
            'slides' => [
                [
                    'file' => 'admin-1.jpg',
                    'title' => 'System Oversight & Platform Security',
                    'text' => 'Monitor accounts, approvals, and ETB transactions.',
                ],
                [
                    'file' => 'admin-2.jpg',
                    'title' => 'Wachemo University Ecosystem',
                    'text' => 'Supporting student innovation across Hossana.',
                ],
                [
                    'file' => 'admin-3.jpg',
                    'title' => 'Dispute Resolution & Quality Control',
                    'text' => 'Ensure fair, transparent collaboration across every task.',
                ],
            ],
        ],
    ];

    return $configs[$role] ?? null;
}

/**
 * Clean inline SVG gradient fallback shown behind (or instead of) a photo.
 */
function carousel_fallback_svg(string $role, int $index): string
{
    $palettes = [
        'student' => [
            ['#FF8A4C', '#C2410C', '#1C1917'],
            ['#FBBF24', '#EA580C', '#1C1917'],
            ['#FB7185', '#9F1239', '#18181B'],
        ],
        'provider' => [
            ['#34D399', '#047857', '#052E2B'],
            ['#2DD4BF', '#0F766E', '#042F2E'],
            ['#6EE7B7', '#059669', '#064E3B'],
        ],
        'admin' => [
            ['#60A5FA', '#1D4ED8', '#0B1120'],
            ['#818CF8', '#4338CA', '#111827'],
            ['#38BDF8', '#0369A1', '#0C1A2B'],
        ],
    ];
    $roleKey = isset($palettes[$role]) ? $role : 'student';
    $slot = $index % 3;
    $colors = $palettes[$roleKey][$slot];
    $gradientId = 'carouselFb' . ucfirst($roleKey) . ($index + 1);
    $shift = $slot * 130;

    return '<svg class="carousel-slide__fallback" viewBox="0 0 1600 900" preserveAspectRatio="xMidYMid slice" aria-hidden="true" focusable="false">'
        . '<defs><linearGradient id="' . e($gradientId) . '" x1="0" y1="0" x2="1" y2="1">'
        . '<stop offset="0" stop-color="' . e($colors[0]) . '"/>'
        . '<stop offset=".55" stop-color="' . e($colors[1]) . '"/>'
        . '<stop offset="1" stop-color="' . e($colors[2]) . '"/>'
        . '</linearGradient></defs>'
        . '<rect width="1600" height="900" fill="url(#' . e($gradientId) . ')"/>'
        . '<circle cx="' . (1260 - $shift) . '" cy="180" r="320" fill="#FFFFFF" opacity=".1"/>'
        . '<circle cx="' . (360 + $shift) . '" cy="760" r="280" fill="#FFFFFF" opacity=".08"/>'
        . '<circle cx="880" cy="420" r="420" fill="#000000" opacity=".12"/>'
        . '<path d="M0 620C280 540 520 720 840 640s480-210 760-120v380H0z" fill="#000000" opacity=".2"/>'
        . '</svg>';
}

/**
 * Render the role dashboard carousel banner.
 */
function render_role_carousel(string $role): void
{
    $config = role_carousel_config($role);
    if ($config === null) {
        return;
    }
    $slides = $config['slides'];
    $count = count($slides);
    if ($count === 0) {
        return;
    }
    ?>
    <section class="carousel carousel--<?= e($config['role']) ?>" data-carousel data-carousel-interval="5200" aria-roledescription="carousel" aria-label="<?= e($config['label']) ?>">
        <div class="carousel__viewport" data-carousel-viewport>
            <div class="carousel__track" data-carousel-track>
                <?php foreach ($slides as $index => $slide): ?>
                    <article class="carousel-slide<?= $index === 0 ? ' is-active' : '' ?>" data-carousel-slide role="group" aria-roledescription="slide" aria-label="<?= ($index + 1) ?> of <?= $count ?>"<?= $index === 0 ? '' : ' aria-hidden="true"' ?>>
                        <?= carousel_fallback_svg($config['role'], $index) ?>
                        <img class="carousel-slide__img" src="<?= e(url('assets/img/' . $slide['file'])) ?>" alt="" width="1600" height="900" draggable="false" decoding="async" loading="<?= $index === 0 ? 'eager' : 'lazy' ?>"<?= $index === 0 ? ' fetchpriority="high"' : '' ?>>
                        <span class="carousel-slide__shade" aria-hidden="true"></span>
                        <div class="carousel-slide__caption">
                            <p class="carousel-slide__eyebrow"><?= e($config['eyebrow']) ?> &middot; <?= ($index + 1) ?> / <?= $count ?></p>
                            <h2 class="carousel-slide__title"><?= e($slide['title']) ?></h2>
                            <p class="carousel-slide__text"><?= e($slide['text']) ?></p>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <button type="button" class="carousel__arrow carousel__arrow--prev" data-carousel-prev aria-label="Previous slide" title="Previous slide"><?= icon('arrow-left') ?></button>
            <button type="button" class="carousel__arrow carousel__arrow--next" data-carousel-next aria-label="Next slide" title="Next slide"><?= icon('arrow-right') ?></button>
            <div class="carousel__dots" role="group" aria-label="Choose a slide">
                <?php foreach ($slides as $index => $slide): ?>
                    <button type="button" class="carousel__dot<?= $index === 0 ? ' is-active' : '' ?>" data-carousel-dot="<?= $index ?>" aria-label="Go to slide <?= ($index + 1) ?>: <?= e($slide['title']) ?>"<?= $index === 0 ? ' aria-current="true"' : '' ?>></button>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php
}
