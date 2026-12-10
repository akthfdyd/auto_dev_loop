# CHROME.md — 로컬 헤드리스 크롬(원격 디버깅) 브라우저 자동화

이 워크스페이스는 CMUX 전용 브라우저 자동화 대신, **로컬 헤드리스 크롬(`--remote-debugging-port=9222`)**에
**Playwright(playwright-core)의 CDP 연결(`connectOverCDP`)**로 접속해 테스트를 자동화합니다.

> **실행 환경(Termux/proot):** 이 워크스페이스는 Android(Termux) 위 Ubuntu proot에서 구동되며 GUI가 없습니다.
> "사용자가 GUI 크롬을 미리 켜 둔다"는 것이 불가능하므로, **에이전트가 `/root/workspace/browser-test/bin/chrome-headless`
> 래퍼로 헤드리스 크롬을 직접 기동**합니다(0장). 2026-12에 전체 플로우(기동 → CDP 연결 → 페이지 로드 → 검증 → 탭 정리)를
> 실측 검증했습니다.

---

## 목차

- [0. 사전 준비 — 헤드리스 크롬 기동 (에이전트)](#0-사전-준비--헤드리스-크롬-기동-에이전트)
- [1. 자동화 드라이버 준비 (playwright-core + CDP 연결)](#1-자동화-드라이버-준비-playwright-core--cdp-연결)
- [2. 브라우저 자동화 레시피](#2-브라우저-자동화-레시피)
- [3. 일반 패턴 요약](#3-일반-패턴-요약)
- [4. 전체 시나리오 스크립트 예시](#4-전체-시나리오-스크립트-예시)
- [5. CMUX와의 차이점 (중요)](#5-cmux와의-차이점-중요)
- [6. 이 환경(Termux/proot) 제약 (실측)](#6-이-환경termuxproot-제약-실측)

---

## 0. 사전 준비 — 헤드리스 크롬 기동 (에이전트)

이 환경에는 GUI 크롬이 없으므로 **에이전트가 직접** `/root/workspace/browser-test/bin/chrome-headless` 래퍼로
헤드리스 크롬을 기동합니다. 래퍼는 로컬 sysroot 라이브러리와 필수 플래그(`--no-sandbox` 등)를 자동으로 걸어주며,
추가 인자는 그대로 chromium에 전달됩니다.

작업을 시작할 때 다음 순서로 확인/기동합니다:

```bash
# 1) 이미 떠 있는지 확인
curl -s http://localhost:9222/json/version

# 2) 응답이 없으면(연결 거부 등) 기동 — 에이전트 세션 종료와 무관하게 생존하도록 setsid 사용
mkdir -p /tmp/chrome-debug-profile
setsid nohup /root/workspace/browser-test/bin/chrome-headless \
  --remote-debugging-port=9222 --user-data-dir=/tmp/chrome-debug-profile \
  about:blank > /tmp/chrome-debug.log 2>&1 < /dev/null &

# 3) 기동 확인
sleep 2 && curl -s http://localhost:9222/json/version
```

- 실측 응답 예: `"Browser": "HeadlessChrome/159.0.8154.6"`
- `--user-data-dir=/tmp/chrome-debug-profile`은 전용 프로필 격리용입니다 (다른 크롬 실행·일회성 덤프와 충돌 방지).
- 기동한 크롬 프로세스는 **종료하지 않고** 여러 테스트에서 재사용합니다. 탭만 정리합니다(4장 참조).
- **격리 원칙:** `browser-test/`는 읽기 전용(래퍼 실행과 require만)이며, 프로필·로그·스크립트 등 스크래치는
  모두 `/tmp/` 아래에 둡니다. 다른 프로그램이 쓰는 포트·파일·설정을 침범하지 않습니다.

---

## 1. 자동화 드라이버 준비 (playwright-core + CDP 연결)

### 1.1 드라이버 — 설치 불필요 (playwright-core 재사용)

Chrome을 직접 실행하지 않고 **이미 떠 있는 인스턴스에 연결만** 하므로 브라우저 바이너리도, npm 설치도 필요 없습니다.
`/root/workspace/browser-test/node_modules/`에 이미 설치된 **playwright-core(1.65.x)**를 그대로 사용합니다.

> `/root/workspace/browser-test/`는 **읽기 전용**입니다. 패키지 추가/업그레이드 금지.
> 스크립트에서는 절대경로 require 또는 `/tmp` 쪽 심볼릭 링크(1.3)로만 참조합니다.

### 1.2 연결 헬퍼 스니펫

모든 자동화 스크립트는 아래 패턴으로 시작합니다. `context.pages()`에 이미 열린 탭이 있으면 재사용하고,
없으면 새 탭을 엽니다 — CMUX의 "surface" 개념 대신, 열려 있는 탭 자체가 상태를 유지하는 대상입니다.

```javascript
// chrome-connect.cjs (템플릿 — 실행할 스크립트 상단에 포함)
const { chromium } = require('/root/workspace/browser-test/node_modules/playwright-core');

async function connect() {
  const browser = await chromium.connectOverCDP('http://localhost:9222');
  const context = browser.contexts()[0] ?? await browser.newContext();
  const page = context.pages()[0] ?? await context.newPage();
  return { browser, context, page };
}

module.exports = { connect };
```

> ESM(`.mjs`)의 `import`는 NODE_PATH를 읽지 않아 모듈 해석이 번거로우므로, 이 워크스페이스의
> 자동화 스크립트는 **CommonJS(`.cjs`) + 절대경로 require**를 표준으로 합니다.

### 1.3 스크립트 저장 위치

자동화 스크립트는 **프로젝트 결과물이 아니므로** `projects/<name>/` 아래에 두지 않습니다.
`/tmp/chrome-driver/<project-name>/` 등 스크래치 경로에 작성하고 실행 후 남겨두거나 지웁니다.

```bash
mkdir -p /tmp/chrome-driver/<project-name>
# 이 아래에 *.cjs 스크립트를 작성 후 `node <script>.cjs`로 실행

# (선택) 절대경로 대신 패키지명 require를 쓰고 싶다면 /tmp 쪽에 심볼릭 링크를 만든다
# ln -s /root/workspace/browser-test/node_modules /tmp/chrome-driver/node_modules
# → 이후 require('playwright-core')가 /tmp/chrome-driver/** 스크립트에서 해석됨
```

> 심볼릭 링크는 `/tmp/` 쪽에만 만든다. `browser-test/` 안쪽은 건드리지 않는다.

---

## 2. 브라우저 자동화 레시피

CMUX 명령과 1:1로 대응되는 Playwright 코드입니다. 모든 예시는 `const { page } = await connect();` 이후를 가정합니다.

### 2.1 내비게이션

```javascript
await page.goto('http://localhost:8000/<project-name>/service/index.html');
await page.goBack();
await page.goForward();
await page.reload();
console.log(page.url());
```

### 2.2 대기 (Wait)

```javascript
await page.waitForLoadState('load');                       // cmux --load-state complete
await page.waitForSelector('#checkout', { timeout: 10000 }); // cmux --selector
await page.getByText('Order confirmed').waitFor();           // cmux --text
await page.waitForURL(/\/dashboard/);                        // cmux --url-contains
await page.waitForFunction(() => window.__appReady === true); // cmux --function
```

### 2.3 DOM 상호작용

```javascript
await page.click("button[type='submit']");
await page.dblclick('.item-row');
await page.hover('#menu');
await page.focus('#email');
await page.check('#terms');
await page.uncheck('#newsletter');
await page.locator('#pricing').scrollIntoViewIfNeeded();

await page.fill('#email', 'ops@example.com');
await page.fill('#email', '');           // 내용 지우기
await page.type('#search', 'chrome');
await page.keyboard.press('Enter');
await page.keyboard.down('Shift');
await page.keyboard.up('Shift');
await page.selectOption('#region', 'us-east');
await page.mouse.wheel(0, 800);
```

### 2.4 검사 (Inspect)

```javascript
// 스냅샷 & 스크린샷
const snapshot = await page.accessibility.snapshot({ interestingOnly: true });
await page.screenshot({ path: '/tmp/chrome-page.png' });

// 구조화된 값 가져오기
await page.title();
page.url();
await page.textContent('h1');
await page.innerHTML('main');
await page.inputValue('#email');
await page.getAttribute("a.primary", 'href');
await page.locator('.row').count();
await page.locator('#checkout').boundingBox();
await page.locator('#total').evaluate(el => getComputedStyle(el).color);

// 상태 확인
await page.locator('#checkout').isVisible();
await page.locator("button[type='submit']").isEnabled();
await page.locator('#terms').isChecked();

// 요소 찾기 (locator 계열)
await page.getByRole('button', { name: 'Continue' });
await page.getByText('Order confirmed');
await page.getByLabel('Email');
await page.getByPlaceholder('Search');
await page.getByAltText('Product image');
await page.getByTitle('Open settings');
await page.getByTestId('save-btn');
await page.locator('.row').first();
await page.locator('.row').last();
await page.locator('.row').nth(2);

// 하이라이트 (디버그용, DOM에 임시 아웃라인 주입)
await page.locator('#checkout').evaluate(el => el.style.outline = '3px solid red');
```

> **Canvas 렌더링(게임 등)은 스냅샷으로 내용을 읽을 수 없습니다.** `GUIDE_GAME.md`의 "내부 상태 노출" 패턴을 그대로 사용하세요.

### 2.5 JavaScript 실행 및 주입

```javascript
await page.evaluate(() => document.title);
await page.addInitScript(() => { window.__chromeReady = true; });
await page.evaluate(() => document.querySelector('#name')?.focus());
await page.addStyleTag({ content: '#debug-banner { display: none !important; }' });
```

### 2.6 상태 & 세션 데이터

```javascript
// 쿠키
await context.cookies();
await context.addCookies([{ name: 'session_id', value: 'abc123', domain: 'example.com', path: '/' }]);
await context.clearCookies();

// 로컬 / 세션 스토리지
await page.evaluate(() => localStorage.setItem('theme', 'dark'));
await page.evaluate(() => localStorage.getItem('theme'));
await page.evaluate(() => sessionStorage.clear());

// 브라우저 상태 저장 / 복원
await context.storageState({ path: '/tmp/chrome-state.json' });
// 복원은 새 컨텍스트 생성 시: browser.newContext({ storageState: '/tmp/chrome-state.json' })
```

### 2.7 탭 관리

```javascript
context.pages();                 // 탭 목록
const newPage = await context.newPage();
await newPage.goto('https://example.com/pricing');
await newPage.bringToFront();    // 탭 전환
await newPage.close();           // 탭 닫기
```

### 2.8 콘솔 & 오류

Playwright는 리스너를 **연결 시점 이후**부터만 캡처합니다. CMUX처럼 나중에 다시 조회하는 `console list`가
없으므로, 관찰이 필요한 스크립트에서는 항상 액션 전에 리스너를 등록하세요.

```javascript
const consoleLogs = [];
const pageErrors = [];
page.on('console', msg => consoleLogs.push({ type: msg.type(), text: msg.text() }));
page.on('pageerror', err => pageErrors.push(String(err)));

// ...동작 수행...

console.log(JSON.stringify({ consoleLogs, pageErrors }, null, 2));
```

여러 스크립트 호출에 걸쳐 로그를 누적하고 싶다면(예: 긴 테스트 세션), `start_server.sh`처럼
**리스너 전용 스크립트를 백그라운드로 계속 띄워두고** 파일에 append 하세요. 자세한 내용은
[5. CMUX와의 차이점](#5-cmux와의-차이점-중요)을 참고하세요.

### 2.9 다이얼로그 & 프레임 & 다운로드

```javascript
// 다이얼로그
page.once('dialog', dialog => dialog.accept());
page.once('dialog', dialog => dialog.accept('Confirmed by automation'));
page.once('dialog', dialog => dialog.dismiss());

// 프레임 (iframe)
const frame = page.frameLocator("iframe[name='checkout']");
await frame.locator('#pay-now').click();

// 다운로드
const [download] = await Promise.all([
  page.waitForEvent('download'),
  page.click('a#download-report'),
]);
await download.saveAs('/tmp/report.csv');
```

---

## 3. 일반 패턴 요약

### 내비게이션 → 대기 → 검사

```javascript
const { page } = await connect();
await page.goto('http://localhost:8000/<project-name>/service/index.html');
await page.waitForLoadState('load');
const snapshot = await page.accessibility.snapshot({ interestingOnly: true });
console.log(await page.title());
```

### 폼 작성 → 성공 확인

```javascript
await page.fill('#email', 'ops@example.com');
await page.fill('#password', process.env.PASSWORD ?? '');
await page.click("button[type='submit']");
await page.getByText('Welcome').waitFor();
await page.locator('#dashboard').isVisible();
```

### 실패 시 디버그 아티팩트 캡처

```javascript
// consoleLogs/pageErrors는 2.8처럼 사전에 리스너를 등록해 둔 배열
await page.screenshot({ path: '/tmp/chrome-failure.png' });
const snapshot = await page.accessibility.snapshot({ interestingOnly: true });
console.log(JSON.stringify({ consoleLogs, pageErrors, snapshot }, null, 2));
```

### 브라우저 세션 저장 & 복원

```javascript
await context.storageState({ path: '/tmp/session.json' });
// ...나중에...
const restoredContext = await browser.newContext({ storageState: '/tmp/session.json' });
const restoredPage = await restoredContext.newPage();
await restoredPage.reload();
```

---

## 4. 전체 시나리오 스크립트 예시

`test/` 체크리스트 한 항목을 검증하는 스크립트는 아래처럼 하나의 파일로 작성해 `node`로 실행합니다.

```javascript
// /tmp/chrome-driver/<project-name>/test-login.cjs
const { chromium } = require('/root/workspace/browser-test/node_modules/playwright-core');

async function main() {
  const browser = await chromium.connectOverCDP('http://localhost:9222');
  const context = browser.contexts()[0] ?? await browser.newContext();
  const page = context.pages()[0] ?? await context.newPage();

  const consoleLogs = [];
  const pageErrors = [];
  page.on('console', msg => consoleLogs.push({ type: msg.type(), text: msg.text() }));
  page.on('pageerror', err => pageErrors.push(String(err)));

  await page.goto('http://localhost:8000/<project-name>/service/index.html');
  await page.waitForLoadState('load');

  await page.fill('#email', 'ops@example.com');
  await page.fill('#password', 'secret');
  await page.click("button[type='submit']");
  await page.getByText('Welcome').waitFor({ timeout: 10000 });

  const passed = await page.locator('#dashboard').isVisible();
  console.log(JSON.stringify({ passed, consoleLogs, pageErrors }, null, 2));

  await page.close();          // 테스트 종료 후 탭 정리 (CMUX의 tab close와 동일한 역할)
  await browser.close();       // CDP 연결만 종료 — 9222 크롬 프로세스 자체는 유지됨
}

main();
```

> **주의(실측):** `page.close()` 직후 스크립트가 바로 종료되면, 실제 탭이 닫히기 전에 프로세스가
> 먼저 끝나 탭이 잠깐(또는 계속) 남아있는 경우가 있었다. `node ... && curl -s http://localhost:9222/json/list`
> 로 확인했을 때 탭이 남아 있으면, `curl "http://localhost:9222/json/close/<targetId>"`로 강제 정리한다
> (`<targetId>`는 `/json/list` 응답의 `id` 필드).

```bash
node /tmp/chrome-driver/<project-name>/test-login.cjs
```

---

## 5. CMUX와의 차이점 (중요)

| 항목 | CMUX | Chrome(9222) + Playwright |
|------|------|----------------------------|
| 브라우저 실행 | CMUX가 내장 브라우저 서피스를 자동 생성 | **에이전트가** browser-test 래퍼로 헤드리스 크롬 기동 ([0. 사전 준비](#0-사전-준비--헤드리스-크롬-기동-에이전트)) |
| 명령 실행 단위 | CLI 명령 한 줄씩 (`cmux browser surface:2 click ...`) | Playwright 스크립트 파일 단위 실행 (`node script.mjs`) — 여러 동작을 한 스크립트에 묶는 것을 권장 |
| 상태 지속성 | 서피스(surface)가 데몬처럼 상태 유지 | 크롬 프로세스와 탭(DOM, localStorage, 쿠키)은 유지되지만, **콘솔 로그 리스너는 스크립트 실행 중에만 유효** — 과거 로그는 재연결 시 조회 불가 |
| 콘솔/오류 이력 조회 | `console list` / `errors list`로 언제든 조회 | 액션 전에 `page.on('console', ...)` 리스너를 등록해야 캡처됨. 세션 전체 로그가 필요하면 리스너 전용 스크립트를 `start_server.sh`처럼 백그라운드로 띄워 파일에 append |
| 탭 정리 | `cmux browser surface:<N> tab close` | `await page.close()` (스크립트 안에서 처리) |
| 서버 실행 | 워크스페이스 루트의 `start_server.sh` | 동일 — 변경 없음 |

**핵심 원칙:** 이 환경에서는 에이전트가 0장의 검증된 명령으로만 헤드리스 크롬을 기동하고, 임의의 대체 브라우저
실행이나 포트 변경을 시도하지 않습니다. `browser-test/`는 읽기 전용, 스크래치는 `/tmp/` 격리로
워크스페이스 바깥의 기존 동작에 영향을 주지 않습니다.

---

## 6. 이 환경(Termux/proot) 제약 (실측)

| 제약 | 내용 | 대응 |
|------|------|------|
| **폰트 전무** | 시스템에 폰트가 하나도 없어 스크린샷의 텍스트가 tofu도 아니고 **아예 렌더링되지 않음** (실측: 텍스트 영역이 완전 공백) | 기능 판정을 스크린샷으로 하지 않는다. `textContent`, `page.evaluate` DOM 값, `console`/`pageerror` 수집으로 판정 |
| **innerText 불신뢰** | headless shell에서 `element.innerText`가 빈 값/0을 반환하는 경우가 있음 (`browser-test/README.md` 4.1) | 텍스트 추출은 반드시 `textContent` 기반 |
| **headless 전용** | GUI/디스플레이가 없으므로 헤드리스 셸만 가능 | 시각 확인을 전제로 하지 않는 테스트 설계 |
| **백그라운드 생존** | 에이전트 셸 세션이 끝나면 `&`만으로 띄운 프로세스가 함께 죽음 | 서버·크롬 모두 `setsid nohup ... < /dev/null &` 패턴으로 기동 |
| **start_server.sh 실행 비트 없음** | `./start_server.sh`는 Permission denied (실측) | `bash start_server.sh`로 실행. 워크스페이스 파일이므로 chmod로 고치지 않음 |

스크린샷은 보조 자료로만 저장하고(`page.screenshot({ path: '/tmp/...' })`) 판정 로직에 사용하지 않습니다.
폰트가 정말 필요해지면 `browser-test/README.md` 2.3의 sysroot 방식을 따를 수 있으나, 이는 `browser-test/`
읽기 전용 원칙에 대한 예외이므로 반드시 사용자와 상의 후 진행한다 (시스템 설치는 금지).
