<?php
/**
 * projects/index.php
 * 하위 디렉토리를 스캔해 상태 기반으로 프로젝트 목록을 노출
 */

$root = __DIR__;
$baseUrl = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');

/**
 * 문서 보기: ?browse=<프로젝트>/<하위경로>
 * - 디렉토리: 파일/폴더 목록
 * - .md 파일: 원문 텍스트 표시
 * - 그 외 파일: 정적 URL로 리다이렉트
 */
if (isset($_GET['browse'])) {
    $rel = trim((string)$_GET['browse'], '/');
    $segs = $rel === '' ? [] : explode('/', $rel);
    foreach ($segs as $sg) {
        if ($sg === '' || $sg === '.' || $sg === '..' || $sg[0] === '.') { http_response_code(400); exit('Bad path'); }
    }
    if (!$segs || $segs[0][0] === '_') { http_response_code(400); exit('Bad path'); }
    $real = realpath($root . '/' . implode('/', $segs));
    $rootReal = realpath($root);
    if ($real === false || strncmp($real, $rootReal . DIRECTORY_SEPARATOR, strlen($rootReal) + 1) !== 0) {
        http_response_code(404); exit('Not found');
    }
    $enc = fn(array $a) => implode('/', array_map('rawurlencode', $a));
    if (is_file($real)) {
        if (strtolower(pathinfo($real, PATHINFO_EXTENSION)) !== 'md') {
            header('Location: ' . $baseUrl . '/' . $enc($segs));
            exit;
        }
        $isFile = true;
        $content = file_get_contents($real);
        $items = [];
    } else {
        $isFile = false;
        $items = [];
        foreach (new DirectoryIterator($real) as $it) {
            if ($it->isDot() || $it->getFilename()[0] === '.') continue;
            $items[] = ['name' => $it->getFilename(), 'dir' => $it->isDir()];
        }
        usort($items, fn($a, $b) => ($b['dir'] <=> $a['dir']) ?: strnatcasecmp($a['name'], $b['name']));
    }
    $self = $baseUrl . '/index.php?browse=';
    ?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<title><?= htmlspecialchars($rel) ?> — 문서 보기</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;background:#0f1117;color:#c9d1d9;padding:20px 14px;max-width:960px;margin:0 auto}
.crumbs{font-size:.9rem;margin-bottom:16px;word-break:break-all;color:#8b949e}
.crumbs a{color:#58a6ff;text-decoration:none}
ul{list-style:none;display:flex;flex-direction:column;gap:8px}
li a{display:block;padding:12px 16px;background:#161b22;border:1px solid #30363d;border-radius:8px;color:#e6edf3;text-decoration:none;word-break:break-all}
li a:hover{border-color:#58a6ff}
pre{white-space:pre-wrap;word-break:break-word;background:#161b22;border:1px solid #30363d;border-radius:8px;padding:16px;font:.88rem/1.6 ui-monospace,Menlo,monospace}
.empty{color:#484f58;padding:24px;text-align:center}
.hidden{display:none!important}
.tabs{display:flex;gap:8px;margin-bottom:12px}
.tabs button{padding:6px 14px;border-radius:8px;border:1px solid #30363d;background:#161b22;color:#8b949e;font-size:.85rem;cursor:pointer}
.tabs button.on{border-color:#58a6ff;color:#58a6ff;background:#1c2333}
.md{background:#161b22;border:1px solid #30363d;border-radius:8px;padding:8px 20px 16px;line-height:1.7;font-size:.95rem;overflow-wrap:anywhere}
.md h1,.md h2,.md h3,.md h4{color:#e6edf3;margin:1.3em 0 .5em;line-height:1.3}
.md h1{font-size:1.6rem;border-bottom:1px solid #30363d;padding-bottom:.3em}
.md h2{font-size:1.3rem;border-bottom:1px solid #30363d;padding-bottom:.3em}
.md h3{font-size:1.1rem}.md h4{font-size:1rem}
.md p,.md ul,.md ol,.md blockquote,.md pre,.md table{margin:.7em 0}
.md ul,.md ol{padding-left:1.5em}
.md li.task{list-style:none;margin-left:-1.3em}
.md code{background:#0d1117;border:1px solid #30363d;border-radius:4px;padding:1px 5px;font:.85em ui-monospace,Menlo,monospace}
.md pre{background:#0d1117;border:1px solid #30363d;border-radius:8px;padding:12px;overflow-x:auto;white-space:pre}
.md pre code{border:0;padding:0;background:none}
.md blockquote{border-left:3px solid #30363d;padding-left:12px;color:#8b949e}
.md table{border-collapse:collapse;display:block;overflow-x:auto}
.md th,.md td{border:1px solid #30363d;padding:6px 12px}
.md th{background:#0d1117}
.md a{color:#58a6ff}
.md hr{border:0;border-top:1px solid #30363d;margin:1.2em 0}
.md .done{color:#3fb950}.md .todo{color:#8b949e}.md .drop{color:#6e7681;text-decoration:line-through}
</style>
</head>
<body>
<div class="crumbs">
    <a href="<?= $baseUrl ?>/index.php">📦 대시보드</a>
    <?php $acc = []; foreach ($segs as $i => $sg): $acc[] = $sg; ?>
        / <?php if ($i < count($segs) - 1): ?>
            <a href="<?= $self . $enc($acc) ?>"><?= htmlspecialchars($sg) ?></a>
        <?php else: ?><?= htmlspecialchars($sg) ?><?php endif; ?>
    <?php endforeach; ?>
</div>
<?php if ($isFile): ?>
    <div class="tabs"><button id="tabMd" class="on">렌더링</button><button id="tabRaw">원문</button></div>
    <div class="md" id="md"></div>
    <pre id="raw" class="hidden"><?= htmlspecialchars($content) ?></pre>
    <script>
    (function () {
        const src = <?= json_encode($content, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
        const esc = t => t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        function inline(t) {
            const codes = [];
            t = esc(t).replace(/`([^`]+)`/g, (_, c) => { codes.push(c); return '\u0000' + (codes.length - 1) + '\u0000'; });
            t = t.replace(/\[([^\]]+)\]\(([^)\s]+)\)/g, (_, a, u) => /^(https?:|mailto:|#|\.{0,2}\/|[\w.-]+(\/|$))/i.test(u) ? '<a href="' + u + '">' + a + '</a>' : a);
            t = t.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>').replace(/(^|[^*])\*([^*\s][^*]*)\*/g, '$1<em>$2</em>').replace(/~~([^~]+)~~/g, '<del>$1</del>');
            return t.replace(/\u0000(\d+)\u0000/g, (_, i) => '<code>' + codes[i] + '</code>');
        }
        function render(md) {
            const L = md.replace(/\r\n?/g, '\n').split('\n'); let out = '', i = 0;
            const isTable = k => /^\s*\|.*\|\s*$/.test(L[k] || '');
            while (i < L.length) {
                let l = L[i], m;
                if ((m = l.match(/^\s*```(.*)$/))) {
                    const buf = []; i++;
                    while (i < L.length && !/^\s*```\s*$/.test(L[i])) buf.push(L[i++]);
                    i++; out += '<pre><code>' + esc(buf.join('\n')) + '</code></pre>'; continue;
                }
                if ((m = l.match(/^(#{1,6})\s+(.*)$/))) { const n = Math.min(m[1].length, 4); out += '<h' + n + '>' + inline(m[2]) + '</h' + n + '>'; i++; continue; }
                if (/^\s*([-*_])(\s*\1){2,}\s*$/.test(l)) { out += '<hr>'; i++; continue; }
                if (isTable(i) && /^\s*\|?[\s:|-]+\|[\s:|-]*$/.test(L[i + 1] || '')) {
                    const row = r => r.trim().replace(/^\||\|$/g, '').split('|').map(c => c.trim());
                    out += '<table><thead><tr>' + row(L[i]).map(c => '<th>' + inline(c) + '</th>').join('') + '</tr></thead><tbody>'; i += 2;
                    while (i < L.length && isTable(i)) { out += '<tr>' + row(L[i]).map(c => '<td>' + inline(c) + '</td>').join('') + '</tr>'; i++; }
                    out += '</tbody></table>'; continue;
                }
                if (/^\s*>/.test(l)) { const buf = []; while (i < L.length && /^\s*>/.test(L[i])) buf.push(L[i++].replace(/^\s*>\s?/, '')); out += '<blockquote>' + render(buf.join('\n')) + '</blockquote>'; continue; }
                if (/^\s*([-*+]|\d+\.)\s+/.test(l)) {
                    const ord = /^\s*\d+\./.test(l); out += ord ? '<ol>' : '<ul>';
                    while (i < L.length && (m = L[i].match(/^\s*(?:[-*+]|\d+\.)\s+(.*)$/))) {
                        let t = m[1], c = '', cls = '', k;
                        if ((k = t.match(/^\[([ oxX])\]\s*(.*)$/))) {
                            cls = ' class="task"';
                            c = k[1] === 'o' ? '<span class="done">☑</span> ' : (k[1] === ' ' ? '<span class="todo">☐</span> ' : '<span class="drop">☒</span> ');
                            t = k[2];
                            t = k[1].toLowerCase() === 'x' ? '<span class="drop">' + inline(t) + '</span>' : inline(t);
                        } else t = inline(t);
                        out += '<li' + cls + '>' + c + t + '</li>'; i++;
                    }
                    out += ord ? '</ol>' : '</ul>'; continue;
                }
                if (/^\s*$/.test(l)) { i++; continue; }
                const buf = [];
                while (i < L.length && !/^\s*$/.test(L[i]) && !/^(#{1,6}\s|\s*```|\s*>|\s*([-*+]|\d+\.)\s)/.test(L[i]) && !isTable(i)) buf.push(L[i++]);
                if (!buf.length) { buf.push(L[i++]); }
                out += '<p>' + buf.map(inline).join('<br>') + '</p>';
            }
            return out;
        }
        const md = document.getElementById('md'), raw = document.getElementById('raw');
        md.innerHTML = render(src);
        const tm = document.getElementById('tabMd'), tr = document.getElementById('tabRaw');
        function show(isMd) { md.classList.toggle('hidden', !isMd); raw.classList.toggle('hidden', isMd); tm.classList.toggle('on', isMd); tr.classList.toggle('on', !isMd); }
        tm.onclick = () => show(true); tr.onclick = () => show(false);
    })();
    </script>
<?php else: ?>
    <ul>
    <?php foreach ($items as $it):
        $childSegs = array_merge($segs, [$it['name']]);
        $isMd = !$it['dir'] && strtolower(pathinfo($it['name'], PATHINFO_EXTENSION)) === 'md'; ?>
        <li><a href="<?= $self . $enc($childSegs) ?>"><?= $it['dir'] ? '📁' : ($isMd ? '📄' : '📎') ?> <?= htmlspecialchars($it['name']) ?></a></li>
    <?php endforeach; ?>
    <?php if (!$items): ?><li class="empty">비어 있음</li><?php endif; ?>
    </ul>
<?php endif; ?>
</body>
</html>
<?php
    exit;
}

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





        .card-actions { display: flex; gap: 8px; margin-top: 4px; }
        .btn {
            flex: 1;
            text-align: center;
            padding: 10px 12px;
            border-radius: 8px;
            border: 1px solid #30363d;
            background: #0f1117;
            color: #c9d1d9;
            font-size: 0.88rem;
            text-decoration: none;
            transition: border-color 0.2s, color 0.2s;
        }
        .btn:hover { border-color: #58a6ff; color: #58a6ff; }
        .btn-run { background: #1c2333; color: #58a6ff; border-color: #58a6ff; }
        .btn-disabled { color: #484f58; cursor: not-allowed; }
        .btn-disabled:hover { border-color: #30363d; color: #484f58; }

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
                    $docUrl = $baseUrl . '/index.php?browse=' . rawurlencode($p['name']);
                ?>
                <div class="card" data-name="<?= htmlspecialchars(strtolower($p['name'])) ?>" data-status="<?= $p['status'] ?>">
                    <div class="card-header">
                        <div class="card-title"><?= htmlspecialchars($p['name']) ?></div>
                        <span class="card-badge <?= $badgeCls ?>"><?= htmlspecialchars($p['label']) ?></span>
                    </div>
                    <div class="card-actions">
                        <a class="btn" href="<?= htmlspecialchars($docUrl) ?>">📄 문서보기</a>
                        <?php if ($p['hasIndex']): ?>
                            <a class="btn btn-run" href="<?= htmlspecialchars($p['url']) ?>">▶ 실행</a>
                        <?php else: ?>
                            <span class="btn btn-disabled">▶ 실행</span>
                        <?php endif; ?>
                    </div>
                </div>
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
