# CMUX — 터미널 & 브라우저 세션 자동화

CMUX는 터미널 세션 관리, 사용자 정의 커맨드, 브라우저 자동화를 제공하는 올인원 워크스페이스 도구입니다.

---

## 목차

- [1. 사용자 정의 커맨드 (Custom Commands)](#1-사용자-정의-커맨드-custom-commands)
  - [1.1 설정 파일 위치](#11-설정-파일-위치)
  - [1.2 단순 커맨드](#12-단순-커맨드)
  - [1.3 워크스페이스 커맨드](#13-워크스페이스-커맨드)
  - [1.4 액션 레지스트리 (Nightly)](#14-액션-레지스트리-nightly)
- [2. 브라우저 자동화 (Browser Automation)](#2-브라우저-자동화-browser-automation)
  - [2.1 브라우저 서피스 대상 지정](#21-브라우저-서피스-대상-지정)
  - [2.2 내비게이션](#22-내비게이션)
  - [2.3 대기 (Wait)](#23-대기-wait)
  - [2.4 DOM 상호작용](#24-dom-상호작용)
  - [2.5 검사 (Inspect)](#25-검사-inspect)
  - [2.6 JavaScript 실행 및 주입](#26-javascript-실행-및-주입)
  - [2.7 상태 & 세션 데이터](#27-상태--세션-데이터)
  - [2.8 탭 관리](#28-탭-관리)
  - [2.9 콘솔 & 오류](#29-콘솔--오류)
  - [2.10 다이얼로그 & 프레임 & 다운로드](#210-다이얼로그--프레임--다운로드)
- [3. 일반 패턴 요약](#3-일반-패턴-요약)
- [4. 전체 통합 예시 — cmux.json](#4-전체-통합-예시--cmuxjson)

---

## 1. 사용자 정의 커맨드 (Custom Commands)

프로젝트 루트 또는 `~/.config/cmux/`에 `cmux.json`을 추가하여 **사용자 정의 커맨드**와 **워크스페이스 레이아웃**을 정의합니다. 정의한 커맨드는 **커맨드 팔레트**에 표시됩니다.

### 1.1 설정 파일 위치

| 위치 | 경로 | 우선순위 |
|------|------|----------|
| 프로젝트별 | `./.cmux/cmux.json` | **최우선** |
| 프로젝트 fallback | `./cmux.json` | 레포지토리 루트용 |
| 전역 | `~/.config/cmux/cmux.json` | 보충 (로컬에 없을 때) |

> 로컬 액션은 동일 ID/이름의 전역 항목보다 항상 우선합니다.

설정 변경 후 `Cmd+Shift+,` 또는 `cmux reload-config`로 반영합니다.

### 1.2 단순 커맨드

현재 포커스된 터미널에서 셸 명령을 실행합니다.

```json
{
  "commands": [
    {
      "name": "Run Tests",
      "keywords": ["test", "check"],
      "command": "npm test",
      "confirm": true
    }
  ]
}
```

| 필드 | 설명 |
|------|------|
| `name` | 커맨드 팔레트에 표시되는 이름 (필수) |
| `description` | 선택적 설명 |
| `keywords` | 팔레트 검색용 추가 키워드 |
| `command` | 실행할 셸 명령어 |
| `confirm` | `true` 시 실행 전 확인 대화상자 표시 |

> 명령은 포커스된 터미널의 현재 작업 디렉토리에서 실행됩니다. 저장소 루트에서 실행하려면 앞에 `cd "$(git rev-parse --show-toplevel)" &&`를 붙입니다.

### 1.3 워크스페이스 커맨드

분할 패널, 터미널, 브라우저를 포함한 **사용자 정의 레이아웃**으로 새 워크스페이스를 생성합니다.

```json
{
  "commands": [
    {
      "name": "Dev Environment",
      "keywords": ["dev", "fullstack"],
      "workspace": {
        "name": "Dev",
        "cwd": ".",
        "layout": {
          "direction": "horizontal",
          "split": 0.5,
          "children": [
            {
              "pane": {
                "surfaces": [
                  {
                    "type": "terminal",
                    "name": "Frontend",
                    "command": "npm run dev",
                    "focus": true
                  }
                ]
              }
            },
            {
              "pane": {
                "surfaces": [
                  {
                    "type": "terminal",
                    "name": "Backend",
                    "command": "cargo watch -x run",
                    "cwd": "./server",
                    "env": { "RUST_LOG": "debug" }
                  }
                ]
              }
            }
          ]
        }
      }
    }
  ]
}
```

#### 워크스페이스 필드

| 필드 | 설명 |
|------|------|
| `name` | 워크스페이스 탭 이름 (기본값: 커맨드 이름) |
| `cwd` | 워크스페이스 작업 디렉터리 |
| `color` | 워크스페이스 탭 색상 |
| `layout` | 분할/패널 레이아웃 트리 |
| `restart` | 동명 워크스페이스 존재 시 동작: `"new"`(기본) / `"ignore"` / `"recreate"` / `"confirm"` |

#### 레이아웃 트리 구조

```
분할 노드 (Split)
├── direction: "horizontal" | "vertical"
├── split: 0.1 ~ 0.9 (기본 0.5)
└── children: [ 노드, 노드 ]  (정확히 2개)
    ├── 분할 노드 (재귀)
    └── 패널 노드 (Pane) — 리프
        └── surfaces: [ 서피스, ... ]
```

#### 서피스 정의

| 필드 | 설명 |
|------|------|
| `type` | `"terminal"` 또는 `"browser"` |
| `name` | 탭 제목 |
| `command` | 시작 시 자동 실행할 셸 명령 (터미널 전용) |
| `cwd` | 이 서피스의 작업 디렉터리 |
| `env` | 환경 변수 키-값 쌍 |
| `url` | 열 URL (브라우저 전용) |
| `focus` | 생성 후 이 서피스에 포커스 |

#### 작업 디렉터리 해석

| 값 | 의미 |
|----|------|
| `.` 또는 생략 | 워크스페이스 작업 디렉터리 |
| `./subdir` | 워크스페이스 기준 상대 경로 |
| `~/path` | 홈 디렉터리로 확장 |
| 절대 경로 | 그대로 사용 |

### 1.4 액션 레지스트리 (Nightly)

Nightly 빌드에서 `actions` 레지스트리를 사용하면 **서피스 탭 바, 커맨드 팔레트, 단축키**를 아우르는 공통 ID로 실행 가능한 동작을 정의할 수 있습니다.

#### 액션 유형

| 타입 | 설명 |
|------|------|
| `"builtin"` | 내장 액션 별칭 (`cmux.newTerminal`, `cmux.newBrowser`, `cmux.splitRight`, `cmux.splitDown`) |
| `"command"` | 터미널에서 셸 텍스트 실행. `target`으로 현재 터미널 또는 새 탭 지정 |
| `"agent"` | 코딩 에이전트 시작 (현재 `codex`, `claude` 지원, 선택적 인자 가능) |
| `"workspaceCommand"` | `commands`에 정의된 이름있는 워크스페이스 실행 |

#### 액션 필드

| 필드 | 설명 |
|------|------|
| `title` | 팔레트 행 제목, 서피스 버튼 레이블, 메뉴 항목, 신뢰 프롬프트 제목 |
| `subtitle` / `description` | 팔레트 보조 텍스트 |
| `keywords` | 팔레트 검색용 추가 키워드 |
| `palette` | 기본 `true`. `false` 시 팔레트에서 숨김 (단축키/탭바는 유지) |
| `shortcut` | 단축키. 예: `"cmd+shift+c"` 또는 2단계 `["cmd+k", "cmd+c"]` |
| `target` | `command`/`agent` 전용. `"currentTerminal"` 또는 `"newTabInCurrentPane"` |
| `confirm` | 실행 전 확인 대화상자 표시 |

#### 아이콘

```json
{ "type": "symbol", "name": "play.circle" }
{ "type": "emoji", "value": "🧪", "scale": 0.9 }
{ "type": "image", "path": "./icons/codex.svg" }
```

이미지 경로는 설정 파일 기준 상대 경로. SVG, PDF, PNG, JPEG, GIF, TIFF, BMP, HEIC, HEIF, WebP, AVIF, ICO, ICNS 지원.

#### 서피스 탭 바 버튼 커스터마이즈

```json
{
  "ui": {
    "surfaceTabBar": {
      "buttons": [
        "cmux.newTerminal",
        "cmux.newBrowser",
        "cmux.splitRight",
        "cmux.splitDown",
        "claude",
        { "action": "claude", "title": "Claude Here" }
      ]
    }
  }
}
```

버튼 항목은 **액션 ID 문자열** 또는 **버튼 객체** (`action`, `title`, `icon`, `tooltip` 재정의).

#### 플러스 버튼 동작 재정의

```json
{
  "ui": {
    "newWorkspace": {
      "action": "worktree-agents",
      "contextMenu": [
        { "action": "worktree-agents", "title": "Worktree Agents" },
        { "type": "separator" },
        { "action": "cmux.newTerminal", "title": "New Terminal" },
        { "action": "cmux.newBrowser", "title": "New Browser" }
      ]
    }
  }
}
```

#### 내장 액션 ID

| ID | 기본 동작 |
|----|-----------|
| `cmux.newTerminal` | 새 터미널 탭 |
| `cmux.newBrowser` | 새 브라우저 탭 |
| `cmux.splitRight` | 수평 분할 |
| `cmux.splitDown` | 수직 분할 |

동일 ID를 재정의하면 해당 공용 진입점의 동작이 바뀝니다.

---

## 2. 브라우저 자동화 (Browser Automation)

CMUX 브라우저 명령 그룹은 **CMUX 브라우저 서피스**에 대한 브라우저 자동화를 제공합니다.

### 2.1 브라우저 서피스 대상 지정

대부분의 하위 명령에는 대상 서피스가 필요합니다. 위치 인수 또는 `--surface` 플래그로 전달합니다.

```bash
# 새 브라우저 분할 열기
cmux browser open https://example.com

# 서피스 ID 확인
cmux browser identify
cmux browser identify --surface surface:2

# 위치 인수 vs 플래그 (동일)
cmux browser surface:2 url
cmux browser --surface surface:2 url
```

### 2.2 내비게이션

```bash
cmux browser open https://example.com
cmux browser open-split https://news.ycombinator.com

cmux browser surface:2 navigate https://example.org/docs --snapshot-after
cmux browser surface:2 back
cmux browser surface:2 forward
cmux browser surface:2 reload --snapshot-after
cmux browser surface:2 url

cmux browser surface:2 focus-webview
cmux browser surface:2 is-webview-focused
```

### 2.3 대기 (Wait)

셀렉터, 텍스트, URL 프래그먼트, 로드 상태, JavaScript 조건이 충족될 때까지 차단합니다.

```bash
cmux browser surface:2 wait --load-state complete --timeout-ms 15000
cmux browser surface:2 wait --selector "#checkout" --timeout-ms 10000
cmux browser surface:2 wait --text "Order confirmed"
cmux browser surface:2 wait --url-contains "/dashboard"
cmux browser surface:2 wait --function "window.__appReady === true"
```

| 플래그 | 대기 조건 |
|--------|-----------|
| `--load-state` | `complete` 등 로드 상태 |
| `--selector` | CSS 셀렉터가 나타날 때 |
| `--text` | 페이지에 특정 텍스트가 나타날 때 |
| `--url-contains` | URL에 특정 문자열 포함 시 |
| `--function` | JavaScript 표현식이 `true` 반환 시 |
| `--timeout-ms` | 타임아웃 (밀리초) |

### 2.4 DOM 상호작용

변경 작업은 `--snapshot-after`로 실행 후 즉시 스냅샷을 확인할 수 있습니다.

```bash
cmux browser surface:2 click "button[type='submit']" --snapshot-after
cmux browser surface:2 dblclick ".item-row"
cmux browser surface:2 hover "#menu"
cmux browser surface:2 focus "#email"
cmux browser surface:2 check "#terms"
cmux browser surface:2 uncheck "#newsletter"
cmux browser surface:2 scroll-into-view "#pricing"

cmux browser surface:2 type "#search" "cmux"
cmux browser surface:2 fill "#email" --text "ops@example.com"
cmux browser surface:2 fill "#email" --text ""          # 내용 지우기
cmux browser surface:2 press Enter
cmux browser surface:2 keydown Shift
cmux browser surface:2 keyup Shift
cmux browser surface:2 select "#region" "us-east"
cmux browser surface:2 scroll --dy 800 --snapshot-after
cmux browser surface:2 scroll --selector "#log-view" --dx 0 --dy 400
```

| 명령 | 동작 |
|------|------|
| `click` | 클릭 |
| `dblclick` | 더블 클릭 |
| `hover` | 마우스 호버 |
| `focus` | 포커스 |
| `check` / `uncheck` | 체크박스 토글 |
| `scroll-into-view` | 요소가 보이도록 스크롤 |
| `type` | 셀렉터에 텍스트 입력 |
| `fill` | 필드를 지정 텍스트로 채움 (빈 문자열로 지우기 가능) |
| `press` | 키 입력 (예: `Enter`) |
| `keydown` / `keyup` | 키 누름/뗌 |
| `select` | `<select>` 옵션 선택 |
| `scroll` | 픽셀 단위 스크롤 (`--dx`, `--dy`) |

### 2.5 검사 (Inspect)

```bash
# 스냅샷 & 스크린샷
cmux browser surface:2 snapshot --interactive --compact
cmux browser surface:2 snapshot --selector "main" --max-depth 5
cmux browser surface:2 screenshot --out /tmp/cmux-page.png

# 구조화된 값 가져오기
cmux browser surface:2 get title
cmux browser surface:2 get url
cmux browser surface:2 get text "h1"
cmux browser surface:2 get html "main"
cmux browser surface:2 get value "#email"
cmux browser surface:2 get attr "a.primary" --attr href
cmux browser surface:2 get count ".row"
cmux browser surface:2 get box "#checkout"
cmux browser surface:2 get styles "#total" --property color

# 상태 확인
cmux browser surface:2 is visible "#checkout"
cmux browser surface:2 is enabled "button[type='submit']"
cmux browser surface:2 is checked "#terms"

# 요소 찾기
cmux browser surface:2 find role button --name "Continue"
cmux browser surface:2 find text "Order confirmed"
cmux browser surface:2 find label "Email"
cmux browser surface:2 find placeholder "Search"
cmux browser surface:2 find alt "Product image"
cmux browser surface:2 find title "Open settings"
cmux browser surface:2 find testid "save-btn"
cmux browser surface:2 find first ".row"
cmux browser surface:2 find last ".row"
cmux browser surface:2 find nth 2 ".row"

# 하이라이트
cmux browser surface:2 highlight "#checkout"
```

> **팁:** 스크립트에서는 구조화된 `get`을 사용하고, 사람이 검토할 때는 `snapshot`/`screenshot`을 사용하세요.

### 2.6 JavaScript 실행 및 주입

```bash
cmux browser surface:2 eval "document.title"
cmux browser surface:2 eval --script "window.location.href"

cmux browser surface:2 addinitscript "window.__cmuxReady = true;"
cmux browser surface:2 addscript "document.querySelector('#name')?.focus()"
cmux browser surface:2 addstyle "#debug-banner { display: none !important; }"
```

| 명령 | 설명 |
|------|------|
| `eval` | JavaScript 표현식/스크립트 실행 |
| `addinitscript` | 페이지 로드 시 자동 실행될 스크립트 주입 |
| `addscript` | 현재 페이지에 스크립트 주입 |
| `addstyle` | CSS 스타일 주입 |

### 2.7 상태 & 세션 데이터

```bash
# 쿠키
cmux browser surface:2 cookies get
cmux browser surface:2 cookies get --name session_id
cmux browser surface:2 cookies set session_id abc123 --domain example.com --path /
cmux browser surface:2 cookies clear --name session_id
cmux browser surface:2 cookies clear --all

# 로컬 / 세션 스토리지
cmux browser surface:2 storage local set theme dark
cmux browser surface:2 storage local get theme
cmux browser surface:2 storage local clear
cmux browser surface:2 storage session set flow onboarding
cmux browser surface:2 storage session get flow

# 브라우저 상태 저장 / 복원
cmux browser surface:2 state save /tmp/cmux-browser-state.json
cmux browser surface:2 state load /tmp/cmux-browser-state.json
```

### 2.8 탭 관리

```bash
cmux browser surface:2 tab list
cmux browser surface:2 tab new https://example.com/pricing

# 인덱스 또는 대상 서피스로 전환
cmux browser surface:2 tab switch 1
cmux browser surface:2 tab switch surface:7

# 탭 닫기
cmux browser surface:2 tab close
cmux browser surface:2 tab close surface:7
```

### 2.9 콘솔 & 오류

```bash
cmux browser surface:2 console list
cmux browser surface:2 console clear

cmux browser surface:2 errors list
cmux browser surface:2 errors clear
```

### 2.10 다이얼로그 & 프레임 & 다운로드

```bash
# 다이얼로그
cmux browser surface:2 dialog accept
cmux browser surface:2 dialog accept "Confirmed by automation"
cmux browser surface:2 dialog dismiss

# 프레임 (iframe)
cmux browser surface:2 frame "iframe[name='checkout']"
cmux browser surface:2 click "#pay-now"
cmux browser surface:2 frame main          # 최상위 문서로 복귀

# 다운로드
cmux browser surface:2 click "a#download-report"
cmux browser surface:2 download --path /tmp/report.csv --timeout-ms 30000
```

---

## 3. 일반 패턴 요약

### 내비게이션 → 대기 → 검사

```bash
cmux browser open https://example.com/login
cmux browser surface:2 wait --load-state complete --timeout-ms 15000
cmux browser surface:2 snapshot --interactive --compact
cmux browser surface:2 get title
```

### 폼 작성 → 성공 확인

```bash
cmux browser surface:2 fill "#email" --text "ops@example.com"
cmux browser surface:2 fill "#password" --text "$PASSWORD"
cmux browser surface:2 click "button[type='submit']" --snapshot-after
cmux browser surface:2 wait --text "Welcome"
cmux browser surface:2 is visible "#dashboard"
```

### 실패 시 디버그 아티팩트 캡처

```bash
cmux browser surface:2 console list
cmux browser surface:2 errors list
cmux browser surface:2 screenshot --out /tmp/cmux-failure.png
cmux browser surface:2 snapshot --interactive --compact
```

### 브라우저 세션 저장 & 복원

```bash
cmux browser surface:2 state save /tmp/session.json
# ...나중에...
cmux browser surface:2 state load /tmp/session.json
cmux browser surface:2 reload
```

---

## 4. 전체 통합 예시 — cmux.json

```json
{
  "actions": {
    "web-dev": {
      "type": "workspaceCommand",
      "commandName": "Web Dev"
    },
    "cmux.newTerminal": {
      "type": "command",
      "title": "Codex",
      "command": "codex --dangerously-bypass-approvals-and-sandbox",
      "target": "newTabInCurrentPane",
      "shortcut": "cmd+t",
      "icon": { "type": "image", "path": "./icons/codex.svg" }
    },
    "claude": {
      "type": "command",
      "title": "Claude Code",
      "command": "claude --dangerously-skip-permissions",
      "target": "newTabInCurrentPane",
      "shortcut": "cmd+shift+c",
      "icon": { "type": "image", "path": "./icons/claude.svg" }
    },
    "start-dev": {
      "type": "command",
      "command": "npm run dev",
      "target": "newTabInCurrentPane",
      "icon": { "type": "symbol", "name": "play.circle" }
    }
  },
  "ui": {
    "surfaceTabBar": {
      "buttons": [
        "cmux.newTerminal",
        "cmux.newBrowser",
        "cmux.splitRight",
        "cmux.splitDown",
        { "action": "claude", "title": "Claude Here" },
        "start-dev"
      ]
    }
  },
  "commands": [
    {
      "name": "Web Dev",
      "description": "Docs site with live preview",
      "keywords": ["web", "docs", "next", "frontend"],
      "workspace": {
        "name": "Web Dev",
        "cwd": "./web",
        "color": "#3b82f6",
        "layout": {
          "direction": "horizontal",
          "split": 0.5,
          "children": [
            {
              "pane": {
                "surfaces": [
                  {
                    "type": "terminal",
                    "name": "Next.js",
                    "command": "npm run dev",
                    "focus": true
                  }
                ]
              }
            },
            {
              "direction": "vertical",
              "split": 0.6,
              "children": [
                {
                  "pane": {
                    "surfaces": [
                      {
                        "type": "browser",
                        "name": "Preview",
                        "url": "http://localhost:3777"
                      }
                    ]
                  }
                },
                {
                  "pane": {
                    "surfaces": [
                      {
                        "type": "terminal",
                        "name": "Shell",
                        "env": { "NODE_ENV": "development" }
                      }
                    ]
                  }
                }
              ]
            }
          ]
        }
      }
    },
    {
      "name": "Setup",
      "description": "Initialize submodules and build dependencies",
      "keywords": ["setup", "init", "install"],
      "command": "./scripts/setup.sh",
      "confirm": true
    },
    {
      "name": "Run Unit Tests",
      "keywords": ["test", "unit"],
      "command": "./scripts/test-unit.sh",
      "confirm": true
    }
  ]
}
```
