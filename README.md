# 자동 개발 루프 (Auto Dev Loop)

에이전트 기반 자동 개발 워크스페이스. 프로젝트 기획부터 구현, 테스트, 최종 보고까지의 전체 사이클을 표준화된 디렉토리 구조와 로컬 헤드리스 크롬(`localhost:9222` 원격 디버깅) + Playwright 브라우저 자동화로 실행합니다.

> **실행 환경:** Android(Termux) 위 Ubuntu proot — GUI가 없어 헤드리스 크롬만 사용합니다. 자동화 상세는 `CHROME.md` 참조.

---

## 워크스페이스 구조

```
auto_dev_loop/
├── AGENTS.md            # 에이전트 가이드 (개발 프로세스 정의)
├── CHROME.md            # 로컬 크롬(9222) + Playwright 브라우저 자동화 가이드
├── GUIDE_GAME.md        # 게임 프로젝트 가이드 (선택)
├── start_server.sh      # PHP 개발 서버 실행 스크립트
├── projects/            # 모든 프로젝트 루트 (서버 document root)
│   ├── tetris/
│   ├── snake-game/
│   ├── kanban-board/
│   ├── stock-portfolio-manager/
│   └── <new-project>/
└── README.md            # 본 파일
```

> **규칙:** 워크스페이스 루트에 새 파일을 추가하지 않습니다. 모든 결과물은 `projects/` 아래에 둡니다.

---

## 시작하기

### 1. 개발 서버 실행

워크스페이스 루트에서 PHP 서버를 백그라운드로 실행합니다.

```bash
# start_server.sh에 실행 비트가 없으므로 bash로 실행 (세션과 무관하게 생존하도록 setsid)
setsid nohup bash start_server.sh > /tmp/php-server.log 2>&1 < /dev/null &
```

- **기본 포트:** 8000 (`PHP_SERVER_PORT` 환경변수로 변경 가능)
- **Document Root:** `projects/` 디렉토리
- **접근 URL:** `http://localhost:8000/<project-name>/service/index.html`

### 2. 새 프로젝트 생성

```bash
mkdir -p projects/<project-name>/{plan,spec,todo,test,result,service}
```

6개 디렉토리는 각각 다음 역할을 합니다:

| 디렉토리 | 역할 | 파일 형식 |
|----------|------|-----------|
| `plan/` | 기능, 방향성, 기술 스택 정의 | `.md` |
| `spec/` | 상세 명세 (데이터 모델, UI, 알고리즘) | `.md` |
| `todo/` | 구현 단위 체크리스트 | `.md` |
| `test/` | 동작 검증 체크리스트 (헤드리스 크롬(9222)+Playwright 자동화) | `.md` |
| `result/` | 최종 개발 완료 보고서 | `.md` |
| `service/` | 실제 서비스 코드 | `.html`, `.js`, `.css` 등 |

> ⚠ `service/`에는 **문서(.md)를 생성하지 않습니다.** 코드만 둡니다.

---

## 개발 프로세스

### 전체 흐름

```
┌─────────────────────────────────────────────────┐
│  1. 프로젝트 생성                                │
│     mkdir -p projects/<name>/{plan,spec,todo,    │
│                              test,result,service} │
├─────────────────────────────────────────────────┤
│  2. plan/ 작성                                   │
│     기능, 방향성, 기술 스택 정의                  │
├─────────────────────────────────────────────────┤
│  3. spec/ 작성                                   │
│     plan 기반 상세 명세                           │
├─────────────────────────────────────────────────┤
│  4. todo/ 작성                                   │
│     spec 기반 구현 단위 체크리스트                 │
├─────────────────────────────────────────────────┤
│  5. 개발 ⇄ 테스트 반복 사이클                     │
│     service/ 코드 작성 → test/ 항목 검증           │
│     → todo/ [ ] → [o] 체크                       │
│     실패 시 수정 → 재테스트 (무한 반복)            │
├─────────────────────────────────────────────────┤
│  6. result/ 작성                                 │
│     전체 [o] 완료 후 최종 보고서                   │
└─────────────────────────────────────────────────┘
```

### 반복 사이클 상세

```
┌──────────┐    ┌──────────┐    ┌──────────┐
│ service/ │───▶│  test/   │───▶│  todo/   │
│ 코드 작성 │    │ 항목 검증 │    │ [ ] → [o]│
└──────────┘    └────┬─────┘    └──────────┘
     ▲               │
     │          실패 시
     └──────── 수정 필요 항목 기록
               todo 추가/되돌림 후 재개발
               (무한 반복)
```

---

## 테스트 (로컬 크롬 9222 + Playwright 자동화)

테스트는 로컬 헤드리스 디버깅 크롬(`localhost:9222`)에 Playwright(playwright-core)로 연결해 진행합니다. 별도 테스트
서버를 열지 않고, 반드시 `start_server.sh`를 사용합니다. 크롬 기동 방법과 전체 명령 레퍼런스는
`CHROME.md`를 참고하세요.

### 기본 플로우

```bash
# 0. 디버깅 크롬이 떠 있는지 확인 → 없으면 에이전트가 기동 (CHROME.md 0장 참조)
curl -s http://localhost:9222/json/version

# 1. 워크스페이스 루트에서 서버 실행 (백그라운드)
setsid nohup bash start_server.sh > /tmp/php-server.log 2>&1 < /dev/null &

# 2. playwright-core 스크립트 작성(/tmp/chrome-driver/<project-name>/) 후 실행
node /tmp/chrome-driver/<project-name>/test-<항목>.cjs

# 3. 각 항목 검증 후 test/ 문서에 [o] 체크
```

### 실패 시 디버그

스크립트 안에서 `page.on('console', ...)` / `page.on('pageerror', ...)`로 로그를 수집합니다 (`CHROME.md` 참고).
이 환경은 폰트가 전무해 스크린샷에 텍스트가 렌더링되지 않으므로, 판정은 `textContent`/DOM 기반으로 하고
스크린샷은 보조 자료로만 남깁니다.

### 테스트 종료 후 정리

```javascript
await page.close();     // 브라우저 탭 닫기
await browser.close();  // CDP 연결 종료 (9222 크롬 프로세스는 유지됨)
```

> `start_server.sh`와 디버깅 크롬 프로세스는 계속 유지합니다. 탭만 닫습니다.

---

## 체크리스트 형식

`todo/`와 `test/`에서 사용하는 체크리스트 형식:

```markdown
## 카테고리명
- [ ] 미완료 항목
- [o] 완료 항목
- [x] 폐기된 항목 (사유 기록)
```

---

## 파일 규칙 요약

| 디렉토리 | 허용 파일 | 금지 파일 |
|----------|-----------|-----------|
| `plan/` | `.md` | 코드 파일 |
| `spec/` | `.md` | 코드 파일 |
| `todo/` | `.md` | 코드 파일 |
| `test/` | `.md` | 코드 파일 |
| `result/` | `.md` | 코드 파일 |
| `service/` | `.html`, `.js`, `.css`, `.php` 등 | **`.md` 금지** |

---

## 기여 및 확장

새 프로젝트를 시작하려면 `AGENTS.md`의 전체 프로세스를 따릅니다. 워크스페이스 정책 변경이 필요한 경우 `AGENTS.md`를 수정하고, 브라우저 자동화 관련 변경은 `CHROME.md`를 참조합니다.
