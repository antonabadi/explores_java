<?php

declare(strict_types=1);

require_once __DIR__ . '/../../models/Destination.php';

$pdo = db();
Destination::ensureGuideColumns($pdo);

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

if ($id < 1) {
    setFlash('danger', 'Destination ID is required.');
    redirect('dashboard.php?page=destinations');
}

$stmt = $pdo->prepare('SELECT * FROM destinations WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$destination = $stmt->fetch();

if (!$destination) {
    setFlash('danger', 'Destination not found.');
    redirect('dashboard.php?page=destinations');
}

// Fetch linked areas for region placeholder
$areaStmt = $pdo->prepare(
    'SELECT da.name
     FROM destination_areas da
     JOIN destination_area_map dam ON dam.area_id = da.id
     WHERE dam.destination_id = ?
     ORDER BY da.name ASC'
);
$areaStmt->execute([$id]);
$linkedAreas = $areaStmt->fetchAll(PDO::FETCH_COLUMN);
$defaultRegion = !empty($linkedAreas) ? ($linkedAreas[0] . ', Indonesia') : 'East Java, Indonesia';

/**
 * Helper to upload an image file into assets/images/ and return its relative path.
 */
function handleGuideImageUpload(array $fileInfo, string $prefix, ?string $fallbackUrl = null): ?string
{
    if (($fileInfo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && !empty($fileInfo['tmp_name'])) {
        $ext = strtolower(pathinfo((string) ($fileInfo['name'] ?? ''), PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

        if (in_array($ext, $allowed, true)) {
            $uploadDir = __DIR__ . '/../../../assets/images/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }

            $newName = $prefix . '_' . time() . '_' . uniqid() . '.' . $ext;
            if (move_uploaded_file($fileInfo['tmp_name'], $uploadDir . $newName)) {
                return 'assets/images/' . $newName;
            }
        }
    }

    $trimmed = trim((string) ($fallbackUrl ?? ''));
    return $trimmed !== '' ? $trimmed : null;
}

/**
 * Helper to preview image path inside /cms/dashboard.php.
 */
function guidePreviewSrc(?string $path): string
{
    $path = trim((string) $path);
    if ($path === '') {
        return '';
    }
    if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, '/')) {
        return $path;
    }
    return '../' . ltrim($path, '/');
}

// ─── Handle POST Save ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_guide') {
    $heroTitle     = trim($_POST['hero_title'] ?? '');
    $heroSubtitle  = trim($_POST['hero_subtitle'] ?? '');
    $guideOverview = trim($_POST['guide_overview'] ?? '');

    $heroImageInput = trim($_POST['hero_image'] ?? '');
    $heroImage = handleGuideImageUpload(
        $_FILES['hero_image_file'] ?? [],
        'dest_hero_' . $id,
        $heroImageInput !== '' ? $heroImageInput : ($destination['hero_image'] ?? null)
    );

    // If user explicitly cleared hero_image text input and didn't upload a file, allow clearing
    if ($heroImageInput === '' && (($_FILES['hero_image_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK)) {
        $heroImage = null;
    }

    // Fast Facts JSON
    $fastFactsRaw = $_POST['fast_facts'] ?? [];
    $fastFacts = [
        'region'        => trim((string) ($fastFactsRaw['region'] ?? '')),
        'top_highlight' => trim((string) ($fastFactsRaw['top_highlight'] ?? '')),
        'transit_hub'   => trim((string) ($fastFactsRaw['transit_hub'] ?? '')),
        'best_time'     => trim((string) ($fastFactsRaw['best_time'] ?? '')),
    ];
    $hasFastFacts = array_filter($fastFacts, fn($v) => $v !== '') !== [];
    $fastFactsJson = $hasFastFacts ? json_encode($fastFacts, JSON_UNESCAPED_UNICODE) : null;

    // Top Attractions Repeater JSON
    $attractionsInput = $_POST['attractions'] ?? [];
    $attractionsFiles = $_FILES['attraction_image_files'] ?? [];
    $attractions = [];

    if (is_array($attractionsInput)) {
        foreach ($attractionsInput as $idx => $item) {
            if (!is_array($item)) {
                continue;
            }
            $badge = trim((string) ($item['badge'] ?? ''));
            $title = trim((string) ($item['title'] ?? ''));
            $desc  = trim((string) ($item['description'] ?? ''));
            $img   = trim((string) ($item['image'] ?? ''));

            $rowFile = [
                'name'     => $attractionsFiles['name'][$idx] ?? '',
                'type'     => $attractionsFiles['type'][$idx] ?? '',
                'tmp_name' => $attractionsFiles['tmp_name'][$idx] ?? '',
                'error'    => $attractionsFiles['error'][$idx] ?? UPLOAD_ERR_NO_FILE,
                'size'     => $attractionsFiles['size'][$idx] ?? 0,
            ];

            $uploadedImg = handleGuideImageUpload($rowFile, 'dest_attr_' . $id . '_' . $idx, $img);

            if ($title === '' && $desc === '' && $badge === '') {
                continue;
            }

            $attractions[] = [
                'badge'       => $badge ?: 'Attraction',
                'title'       => $title,
                'description' => $desc,
                'image'       => $uploadedImg ?: 'assets/images/bromo.jpg',
            ];
        }
    }

    $attractionsJson = !empty($attractions) ? json_encode($attractions, JSON_UNESCAPED_UNICODE) : null;

    try {
        $upd = $pdo->prepare(
            'UPDATE destinations
             SET hero_title = ?, hero_subtitle = ?, hero_image = ?, guide_overview = ?, fast_facts = ?, attractions = ?
             WHERE id = ?'
        );
        $upd->execute([
            $heroTitle ?: null,
            $heroSubtitle ?: null,
            $heroImage ?: null,
            $guideOverview ?: null,
            $fastFactsJson,
            $attractionsJson,
            $id,
        ]);

        setFlash('success', 'Destination travel guide saved successfully.');
    } catch (Throwable $e) {
        setFlash('danger', 'Failed to save travel guide: ' . $e->getMessage());
    }

    redirect('dashboard.php?page=destination_guide&id=' . $id);
}

// ─── Prepare Existing Values for Form ─────────────────────────────────────────
$fastFacts = [];
if (!empty($destination['fast_facts'])) {
    $decoded = json_decode((string) $destination['fast_facts'], true);
    if (is_array($decoded)) {
        $fastFacts = $decoded;
    }
}

$attractions = [];
if (!empty($destination['attractions'])) {
    $decoded = json_decode((string) $destination['attractions'], true);
    if (is_array($decoded)) {
        $attractions = $decoded;
    }
}

// Provide at least 1 empty row if none stored yet
if (empty($attractions)) {
    $attractions = [
        ['badge' => '', 'title' => '', 'description' => '', 'image' => ''],
    ];
}

$heroPreview = guidePreviewSrc($destination['hero_image'] ?: $destination['image_thumbnail']);
?>

<main class="main-content">
    <div class="header-bar">
        <div>
            <h1 class="page-title">Travel Guide: <?= e($destination['name']) ?></h1>
            <p class="date-indicator">
                Manage hero banner, overview narrative, fast facts, and top attractions for
                <code class="code-badge">/destination?slug=<?= e($destination['slug']) ?></code>
            </p>
        </div>
        <div style="display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap;">
            <a href="../destination?slug=<?= urlencode($destination['slug']) ?>" target="_blank" class="btn-secondary">
                Preview Live Page &nearr;
            </a>
            <a href="dashboard.php?page=destinations" class="btn-secondary">
                &larr; Back to Destinations
            </a>
        </div>
    </div>

    <?php if ($flash): ?>
        <div class="alert-box alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" style="max-width: 980px; margin: 0 auto; display: flex; flex-direction: column; gap: 1.5rem;">
        <input type="hidden" name="action" value="save_guide">
        <input type="hidden" name="id" value="<?= (int) $destination['id'] ?>">

        <!-- ── Section 1: Hero Banner ── -->
        <section class="glass-card">
            <div class="card-header-row">
                <div>
                    <h2 class="card-title" style="margin-bottom: 0.25rem;">1. Hero Banner Section</h2>
                    <p class="text-muted text-sm">Displayed at the top of the destination travel guide page.</p>
                </div>
            </div>

            <div class="form-grid">
                <div class="form-group" style="grid-column: 1 / -1;">
                    <label for="hero_title">Hero Title <span class="label-hint">(leave empty for default: "<?= e($destination['name']) ?> Java Tour &amp; Travel Guide")</span></label>
                    <input type="text" id="hero_title" name="hero_title" class="form-control"
                           placeholder="<?= e($destination['name']) ?> Java Tour & Travel Guide"
                           value="<?= e($destination['hero_title'] ?? '') ?>">
                </div>

                <div class="form-group" style="grid-column: 1 / -1;">
                    <label for="hero_subtitle">Hero Subtitle <span class="label-hint">(short 1–2 line summary below the title)</span></label>
                    <textarea id="hero_subtitle" name="hero_subtitle" class="form-control" rows="2"
                              placeholder="Discover the Sunrise of Java: Home to..."><?= e($destination['hero_subtitle'] ?? '') ?></textarea>
                </div>

                <div class="form-group">
                    <label for="hero_image_file">Upload Hero Banner Image</label>
                    <input type="file" id="hero_image_file" name="hero_image_file" class="form-control" accept="image/*">
                </div>

                <div class="form-group">
                    <label for="hero_image">Or Hero Image URL / Path <span class="label-hint">(fallback to thumbnail if empty)</span></label>
                    <input type="text" id="hero_image" name="hero_image" class="form-control"
                           placeholder="assets/images/hero.jpg or https://..."
                           value="<?= e($destination['hero_image'] ?? '') ?>">
                </div>
            </div>

            <?php if ($heroPreview !== ''): ?>
                <div style="margin-top: 0.75rem;">
                    <span class="text-muted text-sm" style="display: block; margin-bottom: 0.4rem;">Current Hero / Fallback Thumbnail Preview:</span>
                    <img src="<?= e($heroPreview) ?>" alt="Hero preview"
                         style="width: 100%; max-height: 200px; object-fit: cover; border-radius: 10px; border: 1px solid var(--border-color);">
                </div>
            <?php endif; ?>
        </section>

        <!-- ── Section 2: Overview Narrative ── -->
        <section class="glass-card">
            <div class="card-header-row">
                <div>
                    <h2 class="card-title" style="margin-bottom: 0.25rem;">2. Why Visit <?= e($destination['name']) ?>? (Overview Narrative)</h2>
                    <p class="text-muted text-sm">Supports HTML formatting (like Blog Content) or plain paragraphs separated by a blank line. If left empty, the general destination description will be used.</p>
                </div>
            </div>

            <div class="form-group" style="margin-bottom: 0;">
                <label for="guide_overview">Travel Guide Overview</label>
                <textarea id="guide_overview" name="guide_overview" class="form-control" rows="6"
                          placeholder="Located at the easternmost tip of Java island...&#10;&#10;Whether you're embarking on a midnight trek..."><?= e($destination['guide_overview'] ?? '') ?></textarea>
            </div>
        </section>

        <!-- ── Section 3: Fast Facts Card ── -->
        <section class="glass-card">
            <div class="card-header-row">
                <div>
                    <h2 class="card-title" style="margin-bottom: 0.25rem;">3. Fast Facts Card</h2>
                    <p class="text-muted text-sm">Quick-reference sidebar shown next to the "Why Visit" narrative.</p>
                </div>
            </div>

            <div class="form-grid">
                <div class="form-group">
                    <label for="ff_region">&#x1F4CD; Region</label>
                    <input type="text" id="ff_region" name="fast_facts[region]" class="form-control"
                           placeholder="<?= e($defaultRegion) ?>"
                           value="<?= e($fastFacts['region'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label for="ff_highlight">&#x1F30B; Top Highlight</label>
                    <input type="text" id="ff_highlight" name="fast_facts[top_highlight]" class="form-control"
                           placeholder="e.g. Kawah Ijen Blue Flame"
                           value="<?= e($fastFacts['top_highlight'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label for="ff_transit">&#x1F697; Transit Hub</label>
                    <input type="text" id="ff_transit" name="fast_facts[transit_hub]" class="form-control"
                           placeholder="e.g. Ketapang Ferry Terminal (to Bali)"
                           value="<?= e($fastFacts['transit_hub'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label for="ff_best_time">&#x2600;&#xFE0F; Best Time</label>
                    <input type="text" id="ff_best_time" name="fast_facts[best_time]" class="form-control"
                           placeholder="e.g. May – October (Dry Season)"
                           value="<?= e($fastFacts['best_time'] ?? '') ?>">
                </div>
            </div>
        </section>

        <!-- ── Section 4: Top Attractions Repeater ── -->
        <section class="glass-card">
            <div class="card-header-row">
                <div>
                    <h2 class="card-title" style="margin-bottom: 0.25rem;">4. Top Attractions in <?= e($destination['name']) ?></h2>
                    <p class="text-muted text-sm">Add key landmarks, viewpoints, or nature spots shown in the 3-column attraction grid.</p>
                </div>
                <button type="button" id="addAttractionBtn" class="btn-secondary">
                    + Add Attraction
                </button>
            </div>

            <div id="attractionsList" style="display: flex; flex-direction: column; gap: 1rem;">
                <?php foreach ($attractions as $index => $attr): ?>
                    <?php $attrPreview = guidePreviewSrc($attr['image'] ?? ''); ?>
                    <div class="attraction-row" data-index="<?= (int) $index ?>"
                         style="padding: 1.15rem; border: 1px solid var(--border-color); border-radius: 12px; background: rgba(255,255,255,0.02);">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.85rem;">
                            <strong class="attraction-row-label">Attraction #<?= (int) $index + 1 ?></strong>
                            <button type="button" class="btn-icon btn-delete remove-attraction-btn" title="Remove Attraction">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                            </button>
                        </div>

                        <div class="form-grid">
                            <div class="form-group">
                                <label>Category Badge</label>
                                <input type="text" name="attractions[<?= (int) $index ?>][badge]" class="form-control"
                                       placeholder="e.g. Volcano, Nature & Wildlife"
                                       value="<?= e($attr['badge'] ?? '') ?>">
                            </div>

                            <div class="form-group">
                                <label>Attraction Name</label>
                                <input type="text" name="attractions[<?= (int) $index ?>][title]" class="form-control"
                                       placeholder="e.g. Kawah Ijen Crater"
                                       value="<?= e($attr['title'] ?? '') ?>">
                            </div>

                            <div class="form-group" style="grid-column: 1 / -1;">
                                <label>Short Description</label>
                                <input type="text" name="attractions[<?= (int) $index ?>][description]" class="form-control"
                                       placeholder="One-sentence highlight of this spot"
                                       value="<?= e($attr['description'] ?? '') ?>">
                            </div>

                            <div class="form-group">
                                <label>Upload Image</label>
                                <input type="file" name="attraction_image_files[<?= (int) $index ?>]" class="form-control" accept="image/*">
                            </div>

                            <div class="form-group">
                                <label>Or Image URL / Path</label>
                                <input type="text" name="attractions[<?= (int) $index ?>][image]" class="form-control"
                                       placeholder="assets/images/bromo.jpg"
                                       value="<?= e($attr['image'] ?? '') ?>">
                            </div>
                        </div>

                        <?php if ($attrPreview !== ''): ?>
                            <div style="margin-top: 0.5rem;">
                                <img src="<?= e($attrPreview) ?>" alt="Attraction preview"
                                     style="width: 140px; height: 80px; object-fit: cover; border-radius: 8px; border: 1px solid var(--border-color);">
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- ── Related Modules Info & Submit ── -->
        <section class="glass-card" style="display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap;">
            <div class="text-sm text-muted">
                <strong>Note:</strong> Tour Packages are linked via <a href="dashboard.php?page=tours&destination_id=<?= (int) $destination['id'] ?>" class="btn-link">Tours</a>
                and Blog Articles via <a href="dashboard.php?page=destinations&edit=<?= (int) $destination['id'] ?>" class="btn-link">Edit Destination</a>.
            </div>
            <div style="display: flex; gap: 0.75rem; align-items: center;">
                <a href="dashboard.php?page=destinations" class="btn-secondary">Cancel</a>
                <button type="submit" class="btn-primary">Save Travel Guide</button>
            </div>
        </section>
    </form>
</main>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const list = document.getElementById('attractionsList');
    const addBtn = document.getElementById('addAttractionBtn');
    let nextIndex = list.querySelectorAll('.attraction-row').length;

    function renumberRows() {
        const rows = list.querySelectorAll('.attraction-row');
        rows.forEach((row, i) => {
            const label = row.querySelector('.attraction-row-label');
            if (label) {
                label.textContent = 'Attraction #' + (i + 1);
            }
        });
    }

    list.addEventListener('click', function (e) {
        const removeBtn = e.target.closest('.remove-attraction-btn');
        if (!removeBtn) return;

        const rows = list.querySelectorAll('.attraction-row');
        const row = removeBtn.closest('.attraction-row');
        if (rows.length <= 1) {
            row.querySelectorAll('input').forEach(inp => inp.value = '');
            return;
        }
        row.remove();
        renumberRows();
    });

    addBtn.addEventListener('click', function () {
        const idx = nextIndex++;
        const wrapper = document.createElement('div');
        wrapper.className = 'attraction-row';
        wrapper.dataset.index = idx;
        wrapper.style.cssText = 'padding: 1.15rem; border: 1px solid var(--border-color); border-radius: 12px; background: rgba(255,255,255,0.02);';
        wrapper.innerHTML = `
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.85rem;">
                <strong class="attraction-row-label">Attraction #${list.querySelectorAll('.attraction-row').length + 1}</strong>
                <button type="button" class="btn-icon btn-delete remove-attraction-btn" title="Remove Attraction">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                </button>
            </div>
            <div class="form-grid">
                <div class="form-group">
                    <label>Category Badge</label>
                    <input type="text" name="attractions[${idx}][badge]" class="form-control" placeholder="e.g. Volcano, Nature & Wildlife">
                </div>
                <div class="form-group">
                    <label>Attraction Name</label>
                    <input type="text" name="attractions[${idx}][title]" class="form-control" placeholder="e.g. Kawah Ijen Crater">
                </div>
                <div class="form-group" style="grid-column: 1 / -1;">
                    <label>Short Description</label>
                    <input type="text" name="attractions[${idx}][description]" class="form-control" placeholder="One-sentence highlight of this spot">
                </div>
                <div class="form-group">
                    <label>Upload Image</label>
                    <input type="file" name="attraction_image_files[${idx}]" class="form-control" accept="image/*">
                </div>
                <div class="form-group">
                    <label>Or Image URL / Path</label>
                    <input type="text" name="attractions[${idx}][image]" class="form-control" placeholder="assets/images/bromo.jpg">
                </div>
            </div>
        `;
        list.appendChild(wrapper);
        renumberRows();
    });
});
</script>
