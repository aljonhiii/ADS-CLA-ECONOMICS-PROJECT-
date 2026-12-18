<?php
/**
 * About the Developers — Editorial Team Showcase Partial
 *
 * Included by auth/login.php.
 * Profile details, portfolio links, and transparent studio cutouts were sourced
 * directly from each developer's portfolio website.
 * Member 06 remains an editable placeholder until details & portrait are provided.
 */

$developers = [
    [
        'index'          => '01',
        'first_name'     => 'Aljon',
        'full_name'      => 'Aljon V. Reyes',
        'initials'       => 'AR',
        'eyebrow'        => 'TEAM LEADER',
        'role_top'       => 'LEAD',
        'role_bottom'    => 'DEVELOPER',
        'watermark'      => 'ADS',
        'tagline'        => 'Transforming ideas into practical digital experiences through web apps, mobile systems, and creative technology.',
        'intro_tags'     => ['FULL-STACK DEVELOPER', 'PHP 8 · NODE · MYSQL'],
        'credits_left'   => ['ALJON V. REYES', 'FULL-STACK DEV'],
        'credits_right'  => ['WEB PLATFORMS', 'REST APIS', 'MOBILE & 3D'],
        'sticker_a'      => ['text' => 'HELLO!', 'tone' => 'ink'],
        'sticker_b'      => ['text' => "THAT'S ME!", 'tone' => 'lime'],
        'status_pill'    => 'FULL-STACK DEV',
        'motto'          => 'TURNING IDEAS INTO PRACTICAL WORKING SYSTEMS.',
        'bio'            => 'BS Computer Science student at WMSU serving as Full-Stack Developer—building end-to-end PHP/MySQL web platforms, REST APIs, React Native apps, and hardware-integrated RFID systems.',
        'specs'          => [
            'ROLE'      => 'Full-Stack Developer',
            'EDUCATION' => 'BS Computer Science · WMSU',
            'STACK'     => 'PHP 8, MySQL, JS/TS, Node.js, React Native',
            'HIGHLIGHT' => 'RFID Library Attendance & Tour Booking Systems',
        ],
        'portfolio_url'  => 'https://aljonreyes-portfolio.freedev.app/',
        'portfolio_host' => 'aljonreyes-portfolio.freedev.app',
        'photo'          => APP_BASE . '/assets/img/devs/aljon-cutout.png',
        'photo_alt'      => 'Cutout portrait of Aljon Reyes',
        'theme'          => 'burgundy-classic',
        'script_tone'    => 'lime',
    ],
    [
        'index'          => '02',
        'first_name'     => 'Rhaiza',
        'full_name'      => 'Rhaiza Y. Alberto',
        'initials'       => 'RA',
        'eyebrow'        => 'DATABASE ENGINEER',
        'role_top'       => 'DATABASE',
        'role_bottom'    => 'DEVELOPER',
        'watermark'      => 'ADS',
        'tagline'        => 'Curious by nature — architecting relational schemas, SQL reporting views, and validated database pipelines.',
        'intro_tags'     => ['DATABASE ENGINEER', 'MYSQL · SQL VIEWS · API'],
        'credits_left'   => ['RHAIZA ALBERTO', 'DATABASE ENGINEER'],
        'credits_right'  => ['SQL & SCHEMAS', 'DATA INTEGRITY', 'API VALIDATION'],
        'sticker_a'      => ['text' => 'SQL & DB', 'tone' => 'lime'],
        'sticker_b'      => ['text' => 'RHAIWEB', 'tone' => 'ink'],
        'status_pill'    => 'DATABASE ENGINEER',
        'motto'          => 'CURIOUS BY NATURE, BUILT FOR DATA PRECISION.',
        'bio'            => 'BS Computer Science student and CS Councilor at WMSU serving as Database Engineer—designing InnoDB schemas, SQL reporting views, CSV exports, and data-driven web systems.',
        'specs'          => [
            'ROLE'      => 'Database Engineer',
            'EDUCATION' => 'BS Computer Science · WMSU',
            'STACK'     => 'MySQL / MariaDB, PHP, Laravel, Python, Postman',
            'HIGHLIGHT' => 'CropDirect, SQL Reporting Views & API Validation',
        ],
        'portfolio_url'  => 'https://rhaizaport.gt.tc/',
        'portfolio_host' => 'rhaizaport.gt.tc',
        'photo'          => APP_BASE . '/assets/img/devs/rhaiza-cutout.png',
        'photo_alt'      => 'Cutout portrait of Rhaiza Y. Alberto',
        'theme'          => 'oxblood-split',
        'script_tone'    => 'cream',
    ],
    [
        'index'          => '03',
        'first_name'     => 'Jaymie',
        'full_name'      => 'Jaymie Margaret Tuble',
        'initials'       => 'JM',
        'eyebrow'        => 'QUALITY ASSURANCE',
        'role_top'       => 'QUALITY',
        'role_bottom'    => 'ASSURANCE',
        'watermark'      => 'ADS',
        'tagline'        => 'From problem to dependable system — verifying workflows, edge cases, and database accuracy end to end.',
        'intro_tags'     => ['QUALITY ASSURANCE', 'TESTING · DB VERIFICATION'],
        'credits_left'   => ['JAYMIE TUBLE', 'QUALITY ASSURANCE'],
        'credits_right'  => ['WORKFLOW QA', 'TEST SCENARIOS', 'DATA ACCURACY'],
        'sticker_a'      => ['text' => 'QA LEAD', 'tone' => 'ink'],
        'sticker_b'      => ['text' => 'VERIFIED', 'tone' => 'lime'],
        'status_pill'    => 'QUALITY ASSURANCE',
        'motto'          => 'CLEAN VERIFICATION FOR RELIABLE ACADEMIC SYSTEMS.',
        'bio'            => 'BS Computer Science student at WMSU serving in Quality Assurance—ensuring grading calculations, attendance records, and database exports behave accurately across every workflow.',
        'specs'          => [
            'ROLE'      => 'Quality Assurance',
            'EDUCATION' => 'BS Computer Science (2024–2028) · WMSU',
            'STACK'     => 'PHP, Laravel, MySQL, SQLite, QA Testing',
            'HIGHLIGHT' => 'Grading Management & SmartWash Systems',
        ],
        'portfolio_url'  => 'https://jymargaretportfolio.vercel.app/',
        'portfolio_host' => 'jymargaretportfolio.vercel.app',
        'photo'          => APP_BASE . '/assets/img/devs/jaymie-cutout.png',
        'photo_alt'      => 'Cutout portrait of Jaymie Margaret Tuble',
        'theme'          => 'cream-editorial',
        'script_tone'    => 'lime',
    ],
    [
        'index'          => '04',
        'first_name'     => 'Floralyn',
        'full_name'      => 'Floralyn H. Bernardo',
        'initials'       => 'FB',
        'eyebrow'        => 'UI / UX DESIGNER',
        'role_top'       => 'UI / UX',
        'role_bottom'    => 'DESIGNER',
        'watermark'      => 'ADS',
        'tagline'        => 'Detail-oriented UI/UX Designer crafting intuitive interfaces, visual hierarchy, and thoughtful academic portals.',
        'intro_tags'     => ['UI/UX DESIGNER', 'FIGMA · ADOBE · CSS'],
        'credits_left'   => ['FLORALYN BERNARDO', 'UI/UX DESIGNER'],
        'credits_right'  => ['USER FLOWS', 'UI PRINCIPLES', 'DESIGN CRAFT'],
        'sticker_a'      => ['text' => 'UI / UX', 'tone' => 'ink'],
        'sticker_b'      => ['text' => 'DETAIL FIRST', 'tone' => 'lime'],
        'status_pill'    => 'UI/UX DESIGNER',
        'motto'          => 'DETAIL-ORIENTED DESIGN FOR EVERYDAY CLARITY.',
        'bio'            => 'Motivated BS Computer Science student at WMSU serving as UI/UX Designer—applying usability principles, Figma wireframes, and visual consistency across academic web systems.',
        'specs'          => [
            'ROLE'      => 'UI/UX Designer',
            'EDUCATION' => 'BS Computer Science (Exp. 2028) · WMSU',
            'STACK'     => 'Figma, Adobe Suite, HTML/CSS, JS, PHP, Python',
            'HIGHLIGHT' => 'WMSU Syllabus Approval Portal & Health Connect',
        ],
        'portfolio_url'  => 'https://florresume.site.je/floralyn_resume_cms/',
        'portfolio_host' => 'florresume.site.je',
        'photo'          => APP_BASE . '/assets/img/devs/floralyn-cutout.png',
        'photo_alt'      => 'Cutout portrait of Floralyn H. Bernardo',
        'theme'          => 'crimson-ink',
        'script_tone'    => 'cream',
    ],
    [
        'index'          => '05',
        'first_name'     => 'Jenneke',
        'full_name'      => 'Jenneke Victoria S. Magsayo',
        'initials'       => 'JM',
        'eyebrow'        => 'UI/UX & FRONTEND DEV',
        'role_top'       => 'FRONTEND',
        'role_bottom'    => 'UI / UX',
        'watermark'      => 'ADS',
        'tagline'        => 'Turning ideas into clean, simple, and human-friendly web interfaces built for everyday clarity.',
        'intro_tags'     => ['UI/UX & FRONTEND DEV', 'PLAIN CSS · FIGMA'],
        'credits_left'   => ['JENNEKE MAGSAYO', 'UI/UX & FRONTEND'],
        'credits_right'  => ['PLAIN CSS UI', 'DESIGN SYSTEMS', 'FRONTEND CRAFT'],
        'sticker_a'      => ['text' => 'UI / UX', 'tone' => 'lime'],
        'sticker_b'      => ['text' => 'FRONTEND', 'tone' => 'ink'],
        'status_pill'    => 'UI/UX & FRONTEND',
        'motto'          => 'CLEAN, SIMPLE, AND USER-FRIENDLY WEB INTERFACES.',
        'bio'            => 'Third-year BS Computer Science student at WMSU and UI/UX & Frontend Developer for the BS Economics Grade & Attendance Monitoring System, crafting accessible plain-CSS layouts and BitNovem UI work.',
        'specs'          => [
            'ROLE'      => 'UI/UX & Frontend Developer',
            'EDUCATION' => 'BS Computer Science (3rd Year) · WMSU',
            'STACK'     => 'HTML5, CSS3, JavaScript, PHP, SQL, Figma',
            'HIGHLIGHT' => 'BSE-SPMS UI/UX, ALTSBound & Sherlock Lost-and-Found',
        ],
        'portfolio_url'  => 'https://jennekemagsayo.ct.ws/',
        'portfolio_host' => 'jennekemagsayo.ct.ws',
        'photo'          => APP_BASE . '/assets/img/devs/jenneke-cutout.png',
        'photo_alt'      => 'Cutout portrait of Jenneke Victoria S. Magsayo',
        'theme'          => 'forest-noir',
        'script_tone'    => 'lime',
    ],
    [
        'index'          => '06',
        'first_name'     => 'GOBER LYN',
        'full_name'      => 'Goberlyn Bongabong',
        'initials'       => 'JB',
        'eyebrow'        => 'QUALITY ASSURANCE',
        'role_top'       => 'QUALITY',
        'role_bottom'    => 'ASSURANCE',
        'watermark'      => 'ADS',
        'tagline'        => 'Validating edge cases, user flows, and release readiness so every feature ships cleanly.',
        'intro_tags'     => ['QUALITY ASSURANCE', 'TEST CASES & REVIEWS'],
        'credits_left'   => ['GOBER LYN BONGABONG', 'QUALITY ASSURANCE'],
        'credits_right'  => ['TEST SCENARIOS', 'BUG VERIFICATION', 'RELEASE QA'],
        'sticker_a'      => ['text' => 'SHIP IT!', 'tone' => 'ink'],
        'sticker_b'      => ['text' => 'QA TEAM', 'tone' => 'lime'],
        'status_pill'    => 'QUALITY ASSURANCE',
        'motto'          => 'TESTED THOROUGHLY SO EVERY SEMESTER RUNS SMOOTHLY.',
        'bio'            => 'BS Computer Science student at WMSU serving in Quality Assurance—reviewing system workflows, validating edge cases, and ensuring consistent quality across faculty and dean modules.',
        'specs'          => [
            'ROLE'      => 'Quality Assurance',
            'EDUCATION' => 'BS Computer Science · WMSU',
            'FOCUS'     => 'Functional Testing, Edge Cases & QA Reviews',
            'BASED IN'  => 'Zamboanga City, Philippines',
        ],
        'portfolio_url'  => 'https://goberlyn-bongabong.github.io/bongabong/?fbclid=IwY2xjawWQNrlleHRuA2FlbQIxMABwZG9mBWJyaWQRMTJpNlpmT3FLMG1oWDJtc1ZzcnRjBmFwcF9pZBAyMjIwMzkxNzg4MjAwODkyAAEfKNw_Ha_7qpUTeU8_O93mGpPlcrieqAhtTBBU-Xk3cycTrWjVSTIoyx1V0hI_aem_RXKbRBfO9ouaIhQm8OFjaA',
        'portfolio_host' => '',
        'photo'          => APP_BASE . '/assets/img/devs/jenny-cutout.png',
        'photo_alt'      => 'Cutout portrait of Jenny Lyn Bongabong',
        'theme'          => 'crimson-cream',
        'script_tone'    => 'cream',
    ],
];

$dev_total = count($developers);
$dev_total_padded = str_pad((string)$dev_total, 2, '0', STR_PAD_LEFT);
?>

<!-- ═══════════════════════════════════════════════════════════
     ABOUT THE DEVELOPERS — EDITORIAL INTERACTIVE SHOWCASE
     ═══════════════════════════════════════════════════════════ -->
<div class="dev-showcase-overlay"
     id="devShowcaseOverlay"
     role="dialog"
     aria-modal="true"
     aria-labelledby="devShowcaseHeading"
     aria-hidden="true"
     hidden>

    <div class="dev-showcase-backdrop" data-dev-close></div>

    <div class="dev-showcase-shell">
        <h2 id="devShowcaseHeading" class="visually-hidden">About the Developers — Team of <?php echo $dev_total; ?></h2>

        <!-- Top Editorial Folio Bar -->
        <header class="dev-folio-bar">
            <div class="dev-folio-left">
                <span class="dev-folio-label">ABOUT THE DEVS / 2026</span>
                <span class="dev-folio-sep" aria-hidden="true"></span>
                <span class="dev-folio-project">BSE-SPMS COLLECTIVE</span>
            </div>

            <div class="dev-folio-right">
                <span class="dev-folio-counter" id="devFolioCounter" aria-live="polite">
                    01 / <?php echo $dev_total_padded; ?>
                </span>
                <button type="button"
                        class="dev-close-btn"
                        id="devShowcaseClose"
                        data-dev-close
                        aria-label="Close developer showcase">
                    <span class="dev-close-label">CLOSE</span>
                    <span class="dev-close-icon" aria-hidden="true"><i class="bi bi-x-lg"></i></span>
                </button>
            </div>
        </header>

        <!-- Main Interactive Editorial Stage -->
        <main class="dev-stage"
              id="devShowcaseStage"
              aria-roledescription="carousel"
              aria-label="Development team showcase">

            <!-- Subtle Background Watermark -->
            <div class="dev-bg-watermark" id="devBgWatermark" aria-hidden="true">
                <?php echo htmlspecialchars($developers[0]['watermark']); ?>
            </div>

            <!-- Decorative Four-Point Editorial Sparkles -->
            <svg class="dev-sparkle dev-sparkle-top" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M12 0C12.8 7.5 16.5 11.2 24 12C16.5 12.8 12.8 16.5 12 24C11.2 16.5 7.5 12.8 0 12C7.5 11.2 11.2 7.5 12 0Z"/>
            </svg>
            <svg class="dev-sparkle dev-sparkle-bottom" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M12 0C12.8 7.5 16.5 11.2 24 12C16.5 12.8 12.8 16.5 12 24C11.2 16.5 7.5 12.8 0 12C7.5 11.2 11.2 7.5 12 0Z"/>
            </svg>

            <!-- Swipeable Deck Viewport -->
            <div class="dev-deck-viewport" id="devDeckViewport">
                <?php foreach ($developers as $i => $dev):
                    $is_first = ($i === 0);
                    $has_photo = !empty($dev['photo']);
                    $has_portfolio = !empty($dev['portfolio_url']);
                ?>
                <article class="dev-slide dev-theme-<?php echo htmlspecialchars($dev['theme']); ?><?php echo $is_first ? ' is-active' : ''; ?>"
                         data-dev-slide="<?php echo $i; ?>"
                         data-watermark="<?php echo htmlspecialchars($dev['watermark']); ?>"
                         data-dev-name="<?php echo htmlspecialchars($dev['full_name']); ?>"
                         aria-hidden="<?php echo $is_first ? 'false' : 'true'; ?>"
                         <?php echo $is_first ? '' : 'inert'; ?>>

                    <div class="dev-slide-grid">
                        <!-- Left Editorial Intro Column -->
                        <div class="dev-intro-col">
                            <div class="dev-big-index" aria-hidden="true"><?php echo htmlspecialchars($dev['index']); ?></div>
                            <div class="dev-eyebrow-row">
                                <span class="dev-eyebrow-rule" aria-hidden="true"></span>
                                <span class="dev-eyebrow-text"><?php echo htmlspecialchars($dev['eyebrow']); ?></span>
                            </div>

                            <h3 class="dev-intro-headline">
                                <span class="dev-intro-hi">HI, I'M</span>
                                <span class="dev-intro-script dev-script-<?php echo htmlspecialchars($dev['script_tone']); ?>">
                                    <?php echo htmlspecialchars($dev['first_name']); ?>
                                </span>
                            </h3>

                            <p class="dev-intro-tagline"><?php echo htmlspecialchars($dev['tagline']); ?></p>

                            <ul class="dev-intro-tags" aria-label="Primary specialties">
                                <?php foreach ($dev['intro_tags'] as $tag): ?>
                                    <li><?php echo htmlspecialchars($tag); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>

                        <!-- Right Layered Dual-Card Editorial Spread -->
                        <div class="dev-spread-col">
                            <!-- Card 1: Magazine Cover / Poster Card -->
                            <div class="dev-poster-card<?php echo $has_photo ? ' has-cutout' : ''; ?>">
                                <div class="dev-poster-meta">
                                    <div class="dev-meta-col">
                                        <?php foreach ($dev['credits_left'] as $line): ?>
                                            <span><?php echo htmlspecialchars($line); ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="dev-meta-col dev-meta-right">
                                        <?php foreach ($dev['credits_right'] as $line): ?>
                                            <span><?php echo htmlspecialchars($line); ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <div class="dev-poster-hero">
                                    <div class="dev-poster-word dev-word-solid"><?php echo htmlspecialchars($dev['role_top']); ?></div>
                                    <div class="dev-poster-word dev-word-outline"><?php echo htmlspecialchars($dev['role_bottom']); ?></div>

                                    <!-- Sticker A (overlapping upper-right of display type) -->
                                    <span class="dev-sticker dev-sticker-a dev-sticker-<?php echo htmlspecialchars($dev['sticker_a']['tone']); ?>">
                                        <?php echo htmlspecialchars($dev['sticker_a']['text']); ?>
                                    </span>

                                    <!-- Handwritten Signature Sweeping Across Cutout -->
                                    <span class="dev-poster-signature" aria-hidden="true">
                                        <?php echo htmlspecialchars($dev['first_name']); ?>
                                    </span>
                                </div>

                                <!-- Borderless Editorial Sticker Cutout Portrait (anchored flush bottom-right) -->
                                <div class="dev-portrait-slot<?php echo $has_photo ? ' has-photo' : ''; ?>">
                                    <?php if ($has_photo): ?>
                                        <img src="<?php echo htmlspecialchars($dev['photo']); ?>"
                                             alt="<?php echo htmlspecialchars($dev['photo_alt']); ?>"
                                             class="dev-portrait-cutout"
                                             loading="lazy"
                                             draggable="false">
                                    <?php else: ?>
                                        <div class="dev-portrait-plate" aria-label="<?php echo htmlspecialchars($dev['full_name']); ?> monogram">
                                            <span class="dev-plate-corner dev-plate-tl" aria-hidden="true"></span>
                                            <span class="dev-plate-corner dev-plate-br" aria-hidden="true"></span>
                                            <span class="dev-plate-code" aria-hidden="true">DEV · <?php echo htmlspecialchars($dev['index']); ?></span>
                                            <span class="dev-plate-initials" aria-hidden="true"><?php echo htmlspecialchars($dev['initials']); ?></span>
                                            <span class="dev-plate-caption" aria-hidden="true">PORTRAIT SLOT</span>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="dev-poster-foot">
                                    <span class="dev-status-pill">
                                        <span class="dev-status-dot" aria-hidden="true"></span>
                                        <?php echo htmlspecialchars($dev['status_pill']); ?>
                                    </span>
                                    <p class="dev-poster-motto"><?php echo htmlspecialchars($dev['motto']); ?></p>
                                </div>
                            </div>

                            <!-- Card 2: Companion Bio, Spec Table & Portfolio Card -->
                            <div class="dev-dossier-card">
                                <span class="dev-sticker dev-sticker-b dev-sticker-<?php echo htmlspecialchars($dev['sticker_b']['tone']); ?>">
                                    <?php echo htmlspecialchars($dev['sticker_b']['text']); ?>
                                </span>

                                <div class="dev-dossier-head">
                                    <div>
                                        <span class="dev-dossier-eyebrow">ABOUT ME —</span>
                                        <div class="dev-dossier-name"><?php echo htmlspecialchars($dev['full_name']); ?></div>
                                        <span class="dev-dossier-script" aria-hidden="true"><?php echo htmlspecialchars($dev['first_name']); ?></span>
                                    </div>
                                    <div class="dev-mini-stamp" aria-hidden="true">
                                        <span class="dev-mini-stamp-num"><?php echo htmlspecialchars($dev['index']); ?></span>
                                        <span class="dev-mini-stamp-sub">OF <?php echo $dev_total_padded; ?></span>
                                    </div>
                                </div>

                                <p class="dev-dossier-bio"><?php echo htmlspecialchars($dev['bio']); ?></p>

                                <dl class="dev-spec-table">
                                    <?php foreach ($dev['specs'] as $label => $value): ?>
                                        <div class="dev-spec-row">
                                            <dt><?php echo htmlspecialchars($label); ?></dt>
                                            <dd><?php echo htmlspecialchars($value); ?></dd>
                                        </div>
                                    <?php endforeach; ?>
                                </dl>

                                <?php if ($has_portfolio): ?>
                                    <div class="dev-portfolio-row">
                                        <a href="<?php echo htmlspecialchars($dev['portfolio_url']); ?>"
                                           target="_blank"
                                           rel="noopener noreferrer"
                                           class="dev-portfolio-link">
                                            <span class="dev-portfolio-meta">
                                                <span class="dev-portfolio-kicker">LIVE PORTFOLIO</span>
                                                <span class="dev-portfolio-host"><?php echo htmlspecialchars($dev['portfolio_host']); ?></span>
                                            </span>
                                            <span class="dev-portfolio-arrow" aria-hidden="true">
                                                <i class="bi bi-arrow-up-right"></i>
                                            </span>
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
        </main>

        <!-- Bottom Navigation Dock -->
        <nav class="dev-controls-bar" aria-label="Developer navigation">
            <div class="dev-controls-group">
                <button type="button" class="dev-nav-btn" id="devPrevBtn" aria-label="Previous developer">
                    <i class="bi bi-arrow-left" aria-hidden="true"></i>
                    <span>PREV</span>
                </button>

                <div class="dev-index-pills" role="tablist" aria-label="Choose a developer">
                    <?php foreach ($developers as $i => $dev): ?>
                        <button type="button"
                                class="dev-index-pill<?php echo $i === 0 ? ' is-active' : ''; ?>"
                                role="tab"
                                data-dev-goto="<?php echo $i; ?>"
                                aria-selected="<?php echo $i === 0 ? 'true' : 'false'; ?>"
                                aria-label="Developer <?php echo $dev['index']; ?>: <?php echo htmlspecialchars($dev['full_name']); ?>">
                            <span class="dev-pill-num"><?php echo htmlspecialchars($dev['index']); ?></span>
                            <span class="dev-pill-name"><?php echo htmlspecialchars($dev['first_name']); ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>

                <button type="button" class="dev-nav-btn" id="devNextBtn" aria-label="Next developer">
                    <span>NEXT</span>
                    <i class="bi bi-arrow-right" aria-hidden="true"></i>
                </button>
            </div>

            <div class="dev-gesture-hint" aria-hidden="true">
                <span class="dev-hint-pill">DRAG OR SWIPE &harr;</span>
                <span class="dev-hint-kbd">← →</span>
            </div>
        </nav>

        <!-- Angled Editorial Marquee Ribbon (Yellow + Black Font) -->
        <div class="dev-marquee-strip" aria-hidden="true">
            <div class="dev-marquee-track">
                <span>ADVANCE DATABASE SYSTEM</span><span class="dev-marquee-dot">&bull;</span>
                <span>COLLEGE OF COMPUTING STUDIES</span><span class="dev-marquee-dot">&bull;</span>
                <span>WESTERN MINDANAO STATE UNIVERSITY</span><span class="dev-marquee-dot">&bull;</span>
                <span>SIX DEVELOPERS</span><span class="dev-marquee-dot">&bull;</span>
                <span>PHP 8 &amp; MARIADB</span><span class="dev-marquee-dot">&bull;</span>
                <span>BUILT IN 2026</span><span class="dev-marquee-dot">&bull;</span>
                <span>ADVANCE DATABASE SYSTEM</span><span class="dev-marquee-dot">&bull;</span>
                <span>COLLEGE OF COMPUTING STUDIES</span><span class="dev-marquee-dot">&bull;</span>
                <span>WESTERN MINDANAO STATE UNIVERSITY</span><span class="dev-marquee-dot">&bull;</span>
                <span>SIX DEVELOPERS</span><span class="dev-marquee-dot">&bull;</span>
                <span>PHP 8 &amp; MARIADB</span><span class="dev-marquee-dot">&bull;</span>
                <span>BUILT IN 2026</span><span class="dev-marquee-dot">&bull;</span>
            </div>
        </div>
    </div>
</div>
