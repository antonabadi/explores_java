<?php
// =============================================================================
// FRONTEND VIEW: DESTINATION DETAIL & TRAVEL GUIDE (Explores Java)
// Connected with CMS Models: Destination, Tour, BlogPost
// =============================================================================

declare(strict_types=1);

$slug = trim($_GET['slug'] ?? $_GET['destination'] ?? '');
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

$destination = null;
$areas = [];
$tags = [];
$relatedTours = [];
$relatedBlogs = [];

// Helper escape function
function esc(mixed $val): string {
    return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
}

// 1. Fetch dynamic data from CMS Models if available
try {
    if (file_exists(__DIR__ . '/../cms/config/Database.php')) {
        require_once __DIR__ . '/../cms/config/Database.php';
    }

    if (file_exists(__DIR__ . '/../cms/models/Destination.php')) {
        require_once __DIR__ . '/../cms/models/Destination.php';
        $destModel = new Destination();

        if ($slug !== '') {
            $destination = $destModel->withRelationsBySlug($slug);
        } elseif ($id > 0) {
            $destination = $destModel->withRelations($id);
        }

        if ($destination) {
            $destId = (int) $destination['id'];
            $areas = $destination['areas'] ?? [];
            $tags = $destination['tags'] ?? [];

            // Fetch related tours
            if (file_exists(__DIR__ . '/../cms/models/Tour.php')) {
                require_once __DIR__ . '/../cms/models/Tour.php';
                $tourModel = new Tour();
                $tourSearchResult = $tourModel->search(['destination_id' => $destId], 1, 6);
                $relatedTours = $tourSearchResult['data'] ?? [];
            }

            // Fetch related blog articles & tips
            $relatedBlogs = $destModel->getBlogSuggestions($destId, 3);
        }
    }
} catch (Throwable $e) {
    // Graceful fallback to default guide
    $destination = null;
}

// 2. Default / Fallback Data (Faithfully matching detail-destinasi.jpeg: Banyuwangi)
if (!$destination) {
    $destination = [
        'id' => 99,
        'name' => 'Banyuwangi',
        'slug' => 'banyuwangi',
        'hero_title' => 'Banyuwangi Java Tour & Travel Guide',
        'region_label' => 'East Java',
        'breadcrumb' => 'DESTINATIONS • EAST JAVA',
        'subtitle' => 'Discover the Sunrise of Java: Home to the world-famous Ijen blue flames, pristine national parks, and untouched beaches.',
        'hero_image' => 'assets/images/hero.jpg',
        'description_p1' => 'Located at the easternmost tip of Java island, Banyuwangi is the ultimate gateway for adventure seekers. Known as "The Sunrise of Java," it boasts diverse landscapes ranging from active volcano craters with rare turquoise acid lakes to African-like savannas at Baluran National Park.',
        'description_p2' => 'Whether you\'re embarking on a midnight trek to see the electric blue flames of Mount Ijen or taking a scenic coastal drive before crossing to Bali, Banyuwangi delivers an unforgettable authentic Javanese experience.',
        'fast_facts' => [
            ['icon' => '📍', 'label' => 'Region', 'value' => 'East Java, Indonesia'],
            ['icon' => '🌋', 'label' => 'Top Highlight', 'value' => 'Kawah Ijen Blue Flame'],
            ['icon' => '🚗', 'label' => 'Transit Hub', 'value' => 'Ketapang Ferry Terminal (to Bali)'],
            ['icon' => '☀️', 'label' => 'Best Time', 'value' => 'May – October (Dry Season)'],
        ],
        'attractions' => [
            [
                'badge' => 'Volcano',
                'title' => 'Kawah Ijen Crater',
                'description' => 'Famous for electric blue sulfur flames & acidic lake.',
                'image' => 'assets/images/bromo.jpg',
            ],
            [
                'badge' => 'Nature & Wildlife',
                'title' => 'Baluran National Park',
                'description' => 'Known as the "Little Africa of Java" (Bekol Savanna).',
                'image' => 'assets/images/hills.jpg',
            ],
            [
                'badge' => 'Beach & Conservation',
                'title' => 'Sukamade Turtle Beach',
                'description' => 'Sea turtle nesting site located deep inside Meru Betiri.',
                'image' => 'assets/images/hero.jpg',
            ],
        ],
    ];
} else {
    // Populate helper fields if coming from DB (with CMS Travel Guide overrides)
    $firstArea = !empty($areas) ? $areas[0]['name'] : 'East Java';
    $destination['hero_title'] = !empty($destination['hero_title'])
        ? $destination['hero_title']
        : ($destination['name'] . ' Java Tour & Travel Guide');
    $destination['breadcrumb'] = 'DESTINATIONS • ' . strtoupper($firstArea);
    $destination['subtitle'] = !empty($destination['hero_subtitle'])
        ? $destination['hero_subtitle']
        : (!empty($destination['description'])
            ? $destination['description']
            : 'Explore the natural wonders, rich heritage, and authentic experiences in ' . $destination['name'] . '.');
    $destination['hero_image'] = !empty($destination['hero_image'])
        ? $destination['hero_image']
        : (!empty($destination['image_thumbnail']) ? $destination['image_thumbnail'] : 'assets/images/hero.jpg');

    // Overview paragraphs from guide_overview (separated by blank lines) or fallback
    if (!empty($destination['guide_overview'])) {
        $paragraphs = preg_split('/\R{2,}/', trim((string) $destination['guide_overview'])) ?: [];
        $destination['overview_paragraphs'] = array_values(array_filter(array_map('trim', $paragraphs)));
    } else {
        $destination['overview_paragraphs'] = [
            $destination['description'] ?? 'Discover the incredible sights and cultural charm that make this destination special.',
            'From adventurous nature trails to vibrant local traditions, enjoy an authentic experience curated by local travel experts.',
        ];
    }

    // Fast Facts from CMS JSON or fallback
    $decodedFacts = !empty($destination['fast_facts'])
        ? json_decode((string) $destination['fast_facts'], true)
        : null;
    $factsData = is_array($decodedFacts) ? $decodedFacts : [];

    $destination['fast_facts'] = [
        [
            'icon'  => '📍',
            'label' => 'Region',
            'value' => !empty($factsData['region']) ? $factsData['region'] : ($firstArea . ', Indonesia'),
        ],
        [
            'icon'  => '🌋',
            'label' => 'Top Highlight',
            'value' => !empty($factsData['top_highlight']) ? $factsData['top_highlight'] : ($destination['name'] . ' Natural Wonder'),
        ],
        [
            'icon'  => '🚗',
            'label' => 'Transit Hub',
            'value' => !empty($factsData['transit_hub']) ? $factsData['transit_hub'] : 'Major Railway & Highway Hub',
        ],
        [
            'icon'  => '☀️',
            'label' => 'Best Time',
            'value' => !empty($factsData['best_time']) ? $factsData['best_time'] : 'May – October (Dry Season)',
        ],
    ];

    // Top Attractions from CMS JSON or fallback
    $decodedAttractions = !empty($destination['attractions'])
        ? json_decode((string) $destination['attractions'], true)
        : null;
    if (is_array($decodedAttractions) && !empty($decodedAttractions)) {
        $destination['attractions'] = $decodedAttractions;
    } else {
        $destination['attractions'] = [
            [
                'badge' => 'Volcano',
                'title' => 'Kawah Ijen Crater',
                'description' => 'Famous for electric blue sulfur flames & acidic lake.',
                'image' => 'assets/images/bromo.jpg',
            ],
            [
                'badge' => 'Nature & Wildlife',
                'title' => 'Baluran National Park',
                'description' => 'Known as the "Little Africa of Java" (Bekol Savanna).',
                'image' => 'assets/images/hills.jpg',
            ],
            [
                'badge' => 'Beach & Conservation',
                'title' => 'Sukamade Turtle Beach',
                'description' => 'Sea turtle nesting site located deep inside Meru Betiri.',
                'image' => 'assets/images/hero.jpg',
            ],
        ];
    }
}

// Fallback tours if database returns none
if (empty($relatedTours)) {
    $relatedTours = [
        [
            'id' => 101,
            'title' => '2D1N Midnight Kawah Ijen & Baluran Savanna Tour',
            'duration' => '2 Days 1 Night',
            'badge' => 'Popular',
            'badge_type' => 'popular',
            'description' => 'Complete short trip covering midnight blue flame trekking at Ijen and a morning safari drive across Baluran Savanna.',
            'price_label' => 'Starting from',
            'price_value' => 'Custom Quote',
            'link' => '/packages',
        ],
        [
            'id' => 102,
            'title' => '6D5N Yogyakarta to Bromo & Banyuwangi Overland Tour',
            'duration' => '6 Days 5 Nights',
            'badge' => 'Overland Java',
            'badge_type' => 'overland',
            'description' => 'The iconic Java overland route starting from Keraton Yogyakarta, visiting Prambanan, Bromo sunrise, and ending at Ketapang / Bali.',
            'price_label' => 'Starting from',
            'price_value' => 'Custom Quote',
            'link' => '/packages',
        ],
    ];
}

// Fallback blog articles if database returns none
if (empty($relatedBlogs)) {
    $relatedBlogs = [
        [
            'category_name' => 'Trekking Guide',
            'title' => 'How to Prepare for Mount Ijen Midnight Trek: Gas Masks & Gear Tips',
            'excerpt' => 'Essential advice on what to pack, temperature expectations, and health prerequisites for climbing Kawah Ijen crater.',
            'reading_time' => 5,
            'slug' => 'how-to-prepare-for-mount-ijen-midnight-trek',
        ],
        [
            'category_name' => 'Logistics & Route',
            'title' => 'How to Cross from Banyuwangi (Ketapang) to Bali (Gilimanuk) Ferry Terminal',
            'excerpt' => 'A step-by-step transport guide for international tourists continuing their Java overland trip into Bali.',
            'reading_time' => 4,
            'slug' => 'how-to-cross-from-banyuwangi-to-bali-ferry-terminal',
        ],
        [
            'category_name' => 'Culture & Food',
            'title' => 'Top Culinary Spots in Banyuwangi: Nasi Tempong & Osing Heritage Dishes',
            'excerpt' => 'Explore the unique spicy flavors of traditional Osing tribe cuisine after a long trekking day.',
            'reading_time' => 3,
            'slug' => 'top-culinary-spots-in-banyuwangi',
        ],
    ];
}

// Normalize hero background image
$heroBg = $destination['hero_image'] ?? 'assets/images/hero.jpg';
if (!str_starts_with($heroBg, 'http://') && !str_starts_with($heroBg, 'https://') && !str_starts_with($heroBg, 'assets/') && !str_starts_with($heroBg, '/')) {
    $heroBg = 'assets/images/' . ltrim($heroBg, '/');
}
?>

<!-- ========================================================================= -->
<!-- 1. HERO BANNER SECTION -->
<!-- ========================================================================= -->
<section class="dest-guide-hero" style="background-image: url('<?= esc($heroBg) ?>');">
  <div class="dest-guide-hero-overlay"></div>
  <div class="container dest-guide-hero-container">
    <div class="dest-guide-hero-content">
      <div class="dest-guide-eyebrow">
        <?= esc($destination['breadcrumb'] ?? 'DESTINATIONS • EAST JAVA') ?>
      </div>
      <h1 class="dest-guide-title">
        <?= esc($destination['hero_title'] ?? ($destination['name'] . ' Java Tour & Travel Guide')) ?>
      </h1>
      <p class="dest-guide-subtitle">
        <?= esc($destination['subtitle']) ?>
      </p>
      <div class="dest-guide-hero-actions">
        <a href="#tour-packages" class="btn btn-guide-primary">Explore Tours</a>
        <a href="#why-visit" class="btn btn-guide-secondary">Read Travel Guide</a>
      </div>
    </div>
  </div>
</section>

<!-- ========================================================================= -->
<!-- 2. WHY VISIT & FAST FACTS SECTION -->
<!-- ========================================================================= -->
<section id="why-visit" class="dest-guide-section section-overview">
  <div class="container">
    <div class="dest-overview-grid">
      <!-- Left Narrative Column -->
      <div class="dest-overview-narrative">
        <h2 class="dest-section-title">Why Visit <?= esc($destination['name']) ?>?</h2>
        <div class="dest-overview-text">
          <?php if (!empty($destination['overview_paragraphs'])): ?>
            <?php foreach ($destination['overview_paragraphs'] as $paragraph): ?>
              <p><?= esc($paragraph) ?></p>
            <?php endforeach; ?>
          <?php else: ?>
            <p><?= esc($destination['description_p1'] ?? '') ?></p>
            <?php if (!empty($destination['description_p2'])): ?>
              <p><?= esc($destination['description_p2']) ?></p>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      </div>

      <!-- Right Fast Facts Sidebar Card -->
      <div class="dest-overview-sidebar">
        <div class="dest-fast-facts-card">
          <h3 class="dest-fast-facts-title"><?= esc($destination['name']) ?> Fast Facts</h3>
          <ul class="dest-fast-facts-list">
            <?php foreach (($destination['fast_facts'] ?? []) as $fact): ?>
              <li class="dest-fact-item">
                <span class="dest-fact-icon"><?= $fact['icon'] ?></span>
                <div class="dest-fact-content">
                  <span class="dest-fact-label"><?= esc($fact['label']) ?>:</span>
                  <span class="dest-fact-value"><?= esc($fact['value']) ?></span>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- ========================================================================= -->
<!-- 3. TOP ATTRACTIONS SECTION -->
<!-- ========================================================================= -->
<section class="dest-guide-section section-attractions">
  <div class="container">
    <div class="dest-section-header">
      <h2 class="dest-section-title">Top Attractions in <?= esc($destination['name']) ?></h2>
    </div>

    <div class="dest-attractions-grid">
      <?php foreach (($destination['attractions'] ?? []) as $attraction): ?>
        <?php
          $attImg = $attraction['image'] ?? 'assets/images/bromo.jpg';
          if (!str_starts_with($attImg, 'http://') && !str_starts_with($attImg, 'https://') && !str_starts_with($attImg, 'assets/') && !str_starts_with($attImg, '/')) {
              $attImg = 'assets/images/' . ltrim($attImg, '/');
          }
        ?>
        <article class="dest-attraction-card">
          <div class="dest-attraction-media" style="background-image: url('<?= esc($attImg) ?>');">
            <?php if (!empty($attraction['badge'])): ?>
              <span class="dest-attraction-badge"><?= esc($attraction['badge']) ?></span>
            <?php endif; ?>
          </div>
          <div class="dest-attraction-body">
            <h3 class="dest-attraction-name"><?= esc($attraction['title']) ?></h3>
            <p class="dest-attraction-desc"><?= esc($attraction['description']) ?></p>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ========================================================================= -->
<!-- 4. TOUR PACKAGES SECTION -->
<!-- ========================================================================= -->
<section id="tour-packages" class="dest-guide-section section-packages">
  <div class="container">
    <div class="dest-packages-header">
      <div class="dest-packages-title-block">
        <span class="dest-guide-section-eyebrow">BOOK TOUR PACKAGES</span>
        <h2 class="dest-section-title"><?= esc($destination['name']) ?> Java Tour Packages</h2>
      </div>
      <div class="dest-packages-subtitle-block">
        <p>Private guided tours with flexible itineraries</p>
      </div>
    </div>

    <div class="dest-packages-grid">
      <?php foreach ($relatedTours as $tour): ?>
        <?php
          $tTitle = $tour['title'] ?? 'Custom Tour Package';
          $tDuration = $tour['duration'] ?? ((!empty($tour['duration_days']) ? $tour['duration_days'] . ' Days ' : '') . (!empty($tour['duration_nights']) ? $tour['duration_nights'] . ' Nights' : ''));
          if (empty($tDuration)) {
              $tDuration = 'Flexible Itinerary';
          }
          $tBadge = $tour['badge'] ?? (!empty($tour['package_name']) ? $tour['package_name'] : 'Tour Package');
          $tBadgeType = strtolower(str_replace(' ', '-', (string) ($tour['badge_type'] ?? 'default')));
          $tDesc = $tour['description'] ?? 'Tailor-made private tour with scenic attractions, certified driver-guide, and private transportation.';
          $tPrice = !empty($tour['price']) && is_numeric($tour['price']) ? ('$' . number_format((float) $tour['price'], 0)) : ($tour['price_value'] ?? 'Custom Quote');
          $tLink = !empty($tour['slug']) ? ('/detail?slug=' . urlencode($tour['slug'])) : (!empty($tour['id']) ? ('/detail?id=' . (int) $tour['id']) : '/packages');
        ?>
        <article class="dest-pkg-card">
          <div class="dest-pkg-top-meta">
            <span class="dest-pkg-duration">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10"></circle>
                <polyline points="12 6 12 12 16 14"></polyline>
              </svg>
              <?= esc($tDuration) ?>
            </span>
            <span class="dest-pkg-badge dest-pkg-badge-<?= esc($tBadgeType) ?>">
              <?= esc($tBadge) ?>
            </span>
          </div>

          <h3 class="dest-pkg-title"><?= esc($tTitle) ?></h3>
          <p class="dest-pkg-desc"><?= esc($tDesc) ?></p>

          <div class="dest-pkg-footer">
            <div class="dest-pkg-price-col">
              <span class="dest-pkg-price-label">Starting from</span>
              <span class="dest-pkg-price-value"><?= esc($tPrice) ?></span>
            </div>
            <a href="<?= esc($tLink) ?>" class="btn btn-pkg-action">View Itinerary</a>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ========================================================================= -->
<!-- 5. BLOG ARTICLES & TIPS SECTION -->
<!-- ========================================================================= -->
<section class="dest-guide-section section-guide-blog">
  <div class="container">
    <div class="dest-blog-header">
      <div class="dest-blog-title-block">
        <span class="dest-guide-section-eyebrow">FROM OUR BLOG</span>
        <h2 class="dest-section-title"><?= esc($destination['name']) ?> Travel Articles &amp; Tips</h2>
      </div>
      <a href="/blog" class="dest-blog-link-all">
        View All Articles &rarr;
      </a>
    </div>

    <div class="dest-blog-grid">
      <?php foreach ($relatedBlogs as $post): ?>
        <?php
          $pCategory = $post['category_name'] ?? 'Travel Tips';
          $pTitle = $post['title'] ?? 'Guide & Travel Advice';
          $pExcerpt = $post['excerpt'] ?? 'Useful travel tips and recommendations for your upcoming journey in Java.';
          $pReadTime = (int) ($post['reading_time'] ?? 5);
          $pSlug = $post['slug'] ?? '';
          $pUrl = $pSlug !== '' ? ('/blog-detail?slug=' . urlencode($pSlug)) : '/blog';
        ?>
        <article class="dest-guide-blog-card">
          <div class="dest-guide-blog-body">
            <span class="dest-guide-blog-cat"><?= esc($pCategory) ?></span>
            <h3 class="dest-guide-blog-title">
              <a href="<?= esc($pUrl) ?>"><?= esc($pTitle) ?></a>
            </h3>
            <p class="dest-guide-blog-desc"><?= esc($pExcerpt) ?></p>
          </div>
          <div class="dest-guide-blog-footer">
            <span class="dest-guide-blog-time"><?= $pReadTime ?> min read</span>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>
