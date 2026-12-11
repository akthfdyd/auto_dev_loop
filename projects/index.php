<?php
/**
 * projects/index.php
 * 하위 디렉토리를 스캔해 상태 기반으로 프로젝트 목록을 노출
 */

$root = __DIR__;
$baseUrl = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');

/**
 * todo/ 또는 test/ 디렉토리의 .md 파일에서 완료율 계산
 * [o] = 완료, [ ] = 미완료, [x] = 폐기 (제외)
 * 0.0 ~ 1.0 반환, .md 파일 없으면 null
 */
function getCompletionRate(string $dir): ?float
{
    if (!is_dir($dir)) return null;
    $files = glob("$dir/*.md");
    if (empty($files)) return null;

    $done = 0;
    $total = 0;
    foreach ($files as $f) {
        $lines = file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            if (preg_match('/^- \[([ o])\]/', $line, $m)) {
                $total++;
                if ($m[1] === 'o') $done++;
            }
        }
    }
    if ($total === 0) return null;
    return $done / $total;
}

/**
 * 프로젝트 상태 판별
 * - available  : service/index 존재 + todo/test 모두 완료율 100%
 * - testing    : service/index 존재 + todo/test 중 미완료 있음
 * - preparing  : service/index 없음 + plan/ 또는 spec/ 에 .md 파일 있음
 * - noindex    : service/index 없음 + plan/spec 에도 .md 없음
 */
function getProjectStatus(string $path): array
{
    $hasIndex = is_file("$path/service/index.html")
             || is_file("$path/service/index.php")
             || is_file("$path/index.html")
             || is_file("$path/index.php");

    $hasPlanMd = is_dir("$path/plan")  && !empty(glob("$path/plan/*.md"));
    $hasSpecMd = is_dir("$path/spec")  && !empty(glob("$path/spec/*.md"));

    $todoRate = getCompletionRate("$path/todo");
    $testRate = getCompletionRate("$path/test");

    $hasResult = is_dir("$path/result") && !empty(glob("$path/result/*.md"));

    if ($hasIndex) {
        $todoDone = ($todoRate !== null && $todoRate >= 1.0);
        $testDone = ($testRate !== null && $testRate >= 1.0);
        if (($todoDone && $testDone) || $hasResult) {
            return ['status' => 'available', 'label' => '사용 가능', 'rate' => 1.0];
        }
        // 진행률: todo와 test 완료율의 평균 (없으면 0)
        $rate = (($todoRate ?? 0) + ($testRate ?? 0)) / 2;
        return ['status' => 'testing', 'label' => '테스트 중', 'rate' => $rate];
    }

    if ($hasPlanMd || $hasSpecMd) {
        return ['status' => 'preparing', 'label' => '개발 중', 'rate' => null];
    }

    return ['status' => 'noindex', 'label' => '계획 중', 'rate' => null];
}

function getProjectEntries(string $dir): array
{
    $entries = [];
    foreach (new DirectoryIterator($dir) as $item) {
        if ($item->isDot() || !$item->isDir()) {
            continue;
        }
        $name = $item->getFilename();
        // `_`/`.` 접두 디렉토리는 프로젝트가 아닌 인프라 자산(_pwa 등)이므로 스캔에서 제외
        if ($name[0] === '_' || $name[0] === '.') {
            continue;
        }
        $path = $item->getPathname();

        // 1순위: service/ 하위의 index.html / index.php
        $url = null;
        $serviceDir = "$path/service";
        if (is_dir($serviceDir)) {
            foreach (['index.html', 'index.php'] as $idx) {
                if (is_file("$serviceDir/$idx")) {
                    $url = rawurlencode($name) . "/service/$idx";
                    break;
                }
            }
        }

        // 2순위: 프로젝트 루트의 index.html / index.php (fallback)
        if ($url === null) {
            foreach (['index.html', 'index.php'] as $idx) {
                if (is_file("$path/$idx")) {
                    $url = rawurlencode($name) . "/$idx";
                    break;
                }
            }
        }

        $status = getProjectStatus($path);

        $entries[] = [
            'name'       => $name,
            'dir'        => $name,
            'url'        => $url,
            'hasIndex'   => $url !== null,
            'hasService' => is_dir($serviceDir),
            'type'       => is_dir("$path/.git") ? 'git' : 'dir',
            'status'     => $status['status'],
            'label'      => $status['label'],
            'rate'       => $status['rate'],
        ];
    }

    usort($entries, fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
    return $entries;
}

$projects = getProjectEntries($root);
?>
<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Project Dashboard</title>
    <link rel="manifest" href="/_pwa/manifest.json">
    <meta name="theme-color" content="#0d1117">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Dashboard">
    <link rel="apple-touch-icon" href="/_pwa/icon-180.png">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: #0f1117;
            color: #c9d1d9;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 60px 20px;
        }

        h1 {
            font-size: 2rem;
            color: #58a6ff;
            margin-bottom: 48px;
            letter-spacing: -0.5px;
        }

        .subtitle {
            color: #8b949e;
            margin-bottom: 48px;
            font-size: 0.95rem;
        }

        .search-wrap {
            width: 100%;
            max-width: 640px;
            margin-bottom: 32px;
        }

        .search-input {
            width: 100%;
            padding: 12px 18px;
            background: #161b22;
            border: 1px solid #30363d;
            border-radius: 8px;
            color: #c9d1d9;
            font-size: 0.95rem;
            outline: none;
            transition: border-color 0.2s;
        }

        .search-input:focus { border-color: #58a6ff; }
        .search-input::placeholder { color: #484f58; }

        .filter-wrap {
            display: flex;
            gap: 8px;
            width: 100%;
            max-width: 640px;
            margin: 0 auto 24px;
        }

        .filter-btn {
            flex: 0 0 auto;
            white-space: nowrap;
            padding: 6px 14px;
            border-radius: 8px;
            border: 1px solid #30363d;
            background: #161b22;
            color: #8b949e;
            font-size: 0.82rem;
            cursor: pointer;
            transition: border-color 0.2s, color 0.2s, background 0.2s;
        }

        .filter-btn:hover {
            border-color: #58a6ff;
            color: #c9d1d9;
        }

        .filter-btn.active {
            border-color: #58a6ff;
            background: #1c2333;
            color: #58a6ff;
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 16px;
            width: 100%;
            max-width: 960px;
        }

        .card {
            background: #161b22;
            border: 1px solid #30363d;
            border-radius: 10px;
            padding: 24px;
            transition: border-color 0.2s, transform 0.15s, box-shadow 0.2s;
            text-decoration: none;
            color: inherit;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .card[href]:hover,
        .card.link:hover {
            border-color: #58a6ff;
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(0,0,0,0.3);
            cursor: pointer;
        }

        .card-header {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 8px;
        }



        .card-title {
            font-size: 1rem;
            font-weight: 600;
            color: #e6edf3;
            word-break: break-all;
        }

        .card-badge {
            font-size: 0.72rem;
            padding: 2px 8px;
            border-radius: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: 600;
        }

        .badge-available { background: #0d2b1f; color: #3fb950; }
        .badge-testing   { background: #1c2333; color: #58a6ff; }
        .badge-preparing { background: #2d210d; color: #d29922; }
        .badge-noindex   { background: #1c1f26; color: #6e7681; }




        .empty {
            grid-column: 1 / -1;
            text-align: center;
            padding: 60px 20px;
            color: #484f58;
        }

        .empty .emoji { font-size: 3rem; margin-bottom: 16px; }

        .count {
            margin-top: 40px;
            font-size: 0.82rem;
            color: #30363d;
        }

        .hidden { display: none !important; }

        @media (max-width: 600px) {
            body {
                padding: 32px 12px;
            }

            h1 {
                font-size: 1.5rem;
                margin-bottom: 28px;
            }

            .search-wrap {
                margin-bottom: 20px;
            }

            /* 모바일에서는 상태 칩 5개를 한 행에 균등하게 배치한다. */
            .filter-wrap {
                display: grid;
                grid-template-columns: repeat(5, minmax(0, 1fr));
                gap: 4px;
                margin-bottom: 20px;
            }

            .filter-btn {
                min-width: 0;
                padding: 6px 2px;
                font-size: clamp(0.66rem, 2.9vw, 0.75rem);
                line-height: 1.3;
                letter-spacing: -0.04em;
            }

            .grid {
                grid-template-columns: minmax(0, 1fr);
            }

            .card {
                padding: 20px;
            }
        }
    </style>
</head>
<body>

    <h1>📦 Project Dashboard</h1>

    <?php if (!empty($projects)): ?>
    <div class="search-wrap">
        <input
            type="text"
            class="search-input"
            placeholder="프로젝트 검색…"
            autofocus
            id="searchInput"
            oninput="filterProjects()"
        >
    </div>
    <div class="filter-wrap">
        <button class="filter-btn active" data-filter="all" onclick="setFilter('all')">전체</button>
        <button class="filter-btn" data-filter="available" onclick="setFilter('available')">사용 가능</button>
        <button class="filter-btn" data-filter="testing" onclick="setFilter('testing')">테스트 중</button>
        <button class="filter-btn" data-filter="preparing" onclick="setFilter('preparing')">개발 중</button>
        <button class="filter-btn" data-filter="noindex" onclick="setFilter('noindex')">계획 중</button>
    </div>
    <?php endif; ?>

    <div class="grid" id="grid">
        <?php if (empty($projects)): ?>
            <div class="empty">
                <div class="emoji">📂</div>
                <p>아직 프로젝트가 없습니다.</p>
                <p style="margin-top:8px;font-size:0.85rem">projects/ 디렉토리에 하위 프로젝트를 추가하세요.</p>
            </div>
        <?php else: ?>
            <?php foreach ($projects as $p): ?>
                <?php
                    $badgeCls = match($p['status']) {
                        'available' => 'badge-available',
                        'testing'   => 'badge-testing',
                        'preparing' => 'badge-preparing',
                        'noindex'   => 'badge-noindex',
                    };
                    $cardTag = $p['hasIndex'] ? 'a' : 'div';
                    $href    = $p['hasIndex'] ? 'href="' . htmlspecialchars($p['url']) . '"' : '';
                ?>
                <<?= $cardTag ?> <?= $href ?> class="card<?= $p['hasIndex'] ? ' link' : '' ?>" data-name="<?= htmlspecialchars(strtolower($p['name'])) ?>" data-status="<?= $p['status'] ?>">
                    <div class="card-header">
                        <div class="card-title"><?= htmlspecialchars($p['name']) ?></div>
                        <span class="card-badge <?= $badgeCls ?>"><?= htmlspecialchars($p['label']) ?></span>
                    </div>
                </<?= $cardTag ?>>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div class="count" id="count"></div>

    <!-- 10초마다 자동 갱신 -->
    <script>
        setTimeout(() => { location.reload(); }, 10000);
    </script>

    <script>
        const cards = document.querySelectorAll('.card');
        const countEl = document.getElementById('count');

        function updateCount(visible) {
            countEl.textContent = visible === cards.length
                ? `총 ${cards.length}개 프로젝트`
                : `${visible} / ${cards.length}개 프로젝트`;
        }

        let activeFilter = 'all';

        function setFilter(filter) {
            activeFilter = filter;
            document.querySelectorAll('.filter-btn').forEach(btn => {
                btn.classList.toggle('active', btn.dataset.filter === filter);
            });
            filterProjects();
        }

        function filterProjects() {
            const q = (document.getElementById('searchInput')?.value || '').toLowerCase().trim();
            let visible = 0;
            cards.forEach(card => {
                const matchName = !q || card.dataset.name.includes(q);
                const matchFilter = activeFilter === 'all' || card.dataset.status === activeFilter;
                card.classList.toggle('hidden', !(matchName && matchFilter));
                if (matchName && matchFilter) visible++;
            });
            updateCount(visible);
        }

        // 필터 버튼 생성 시 .filter-btn 요소가 없으면 돔에서 가져오므로 초기 호출 불필요
        if (cards.length > 0) updateCount(cards.length);
    </script>

</body>
</html>
