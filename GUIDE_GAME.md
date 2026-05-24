# GUIDE_GAME.md — 게임 개발 테스트 노하우

> 뱀 게임(Snake Game) 개발 과정에서 얻은 경험을 정리한 문서입니다.
> 다른 게임 프로젝트에도 적용할 수 있는 패턴과 주의점을 담고 있습니다.

---

## 1. 핵심 문제: CMUX 브라우저 지연

### 현상
CMUX 브라우저 자동화 명령(`click`, `eval`, `press` 등) 간 실행 지연이 **수十字ms 이상** 발생합니다.

### 영향
- 자동 이동하는 게임(뱀, 테트리스, 슈팅 등)에서 명령 사이에 게임 상태가 크게 변함
- 예: `click("게임 시작")` → `eval("상태확인")` 사이에 뱀이 벽에 박힘
- 실시간 개입(방향키 입력 등)이 사실상 불가능

### 결론
> **자동 이동이 있는 게임은 CMUX 브라우저 자동화만으로 실시간 테스트할 수 없다.**

---

## 2. 해결 패턴: 수동 틱(Manual Tick) 주입

### 개념
게임 루프를 자동(`setInterval` / `rAF`)으로 돌리지 않고, **테스트 에이전트가 직접 한 프레임씩 호출**하는 방식.

### 구현

```javascript
// game.js — 게임 루프
function tick() {
  if (game.state !== "playing") return;
  update();  // 게임 로직 1스텝 진행
  render();  // 화면 그리기
}

// 자동 재생 (게임 플레이용)
game.intervalId = setInterval(tick, game.speed);

// 수동 틱 (테스트용 — 외부에서 호출 가능)
window.__gameTick = function() {
  if (game.state === "playing") {
    update();
    render();
  }
  return serializeState();  // 현재 상태를 반환
};

// 내부 상태 노출 (테스트 진단용)
window.__gameState = game;
```

### 테스트 사용법

```bash
# 게임 시작
cmux browser click "#btn-start"

# 한 칸만 이동 + 상태 확인
cmux browser eval "window.__gameTick()"
# → {"state":"playing","head":{"x":11,"y":10},"score":0,...}

# 방향 전환 후 이동
cmux browser press ArrowUp
cmux browser eval "window.__gameTick()"
# → {"state":"playing","head":{"x":11,"y":9},"dir":{"x":0,"y":-1},...}
```

### 장점
- 명령 사이에 게임이 멈춰있으므로 **결정적(deterministic) 테스트** 가능
- 내부 상태를 JS eval로 직접 읽어 **정밀한 검증** 가능
- 실시간 반응 불필요 → CMUX 지연과 무관

### 주의점
- 수동 틱 함수는 **테스트 완료 후 제거 또는 비활성화**할 것
- 실제 플레이 시에는 `setInterval` / `rAF` 기반 자동 루프로 동작해야 함
- 빌드 시 `__gameTick` 노출 코드를 제거하는 것을 권장

---

## 3. 해결 패턴: 내부 상태 노출 (State Introspection)

### 개념
게임의 내부 상태를 `window` 객체에 노출하여, `cmux browser eval`로 직접 읽을 수 있게 한다.

### 구현

```javascript
// game.js
window.__gameState = {
  get: () => ({
    state: game.state,
    score: game.score,
    snakeHead: game.snake?.body?.[0],
    snakeDir: game.snake?.direction,
    snakeLen: game.snake?.body.length,
    food: game.food,
    speed: game.speed,
  }),
  // 강제 설정 (테스트 시나리오용)
  setSnakeBody: (body) => { game.snake.body = body; },
  setFood: (pos) => { game.food = pos; },
  setScore: (s) => { game.score = s; },
  setState: (s) => { game.state = s; },
};
```

### 테스트 사용법

```bash
# 현재 상태 읽기
cmux browser eval "JSON.stringify(window.__gameState.get())"

# 특정 시나리오 설정 (자기 몸 충돌 테스트)
cmux browser eval "
  window.__gameState.setSnakeBody([
    {x:5, y:5}, {x:6, y:5}, {x:7, y:5},
    {x:7, y:6}, {x:6, y:6}, {x:5, y:6},
  ]);
  window.__gameState.setFood({x:0, y:0});
  window.__gameTick();
  JSON.stringify(window.__gameState.get());
"
```

### 장점
- Canvas 렌더링 내용을 직접 읽을 필요 없음 (snapshot으로 Canvas 읽기 불가)
- 복잡한 시나리오를 코드로 설정 가능
- 충돌, 경계값 등 엣지 케이스 테스트 용이

---

## 4. 게임 루프 설계 패턴

### 패턴 A: setInterval (권장 — 단순한 게임)

```javascript
function tick() {
  if (game.state !== "playing") return;
  update();
  render();
}

function startGame() {
  if (game.intervalId) clearInterval(game.intervalId);
  // ... 초기화 ...
  game.intervalId = setInterval(tick, game.speed);
}

function endGame() {
  game.state = "gameover";
  if (game.intervalId) {
    clearInterval(game.intervalId);
    game.intervalId = null;
  }
  // ...
}
```

**장점**: 구현 간단, 속도 조절 쉬움, 정지/재개 용이
**단점**: 프레임 드롭 시 게임 로직도 느려짐

### 패턴 B: requestAnimationFrame + Delta Time (정밀한 게임)

```javascript
function gameLoop(timestamp) {
  if (game.state !== "playing") return;
  game.animFrameId = requestAnimationFrame(gameLoop);

  const delta = timestamp - game.lastRenderTime;
  game.lastRenderTime = timestamp;

  // 탭 전환 등으로 거대한 delta가 발생하지 않도록 클램프
  game.accumulator += Math.min(delta, 200);

  // 한 프레임에 최대 N번만 업데이트 (텔레포트 방지)
  let steps = 0;
  while (game.accumulator >= game.speed && steps < MAX_STEPS_PER_FRAME) {
    update();
    game.accumulator -= game.speed;
    steps++;
    if (game.state !== "playing") return;
  }

  // 과도한 누적 방지
  if (game.accumulator > game.speed * 3) {
    game.accumulator = 0;
  }

  render();
}
```

**장점**: 부드러운 렌더링, 디스플레이 주파수 연동
**단점**: 구현 복잡, delta 클램프와 스텝 제한 필수

### ⚠ 공통 주의사항

| 문제 | 원인 | 해결 |
|------|------|------|
| 탭 전환 후 순간이동 | 거대한 delta 값 | `Math.min(delta, 200)` 클램프 |
| 한 프레임에 수십 틱 | while 루프 무제한 | `MAX_STEPS_PER_FRAME` 제한 |
| 게임 오버 후 루프 미정지 | interval/rAF 미해제 | `endGame()`에서 반드시 정리 |
| 재시작 시 루프 중복 | 이전 interval 미해제 | `startGame()` 시작 시 이전 것 정리 |

---

## 5. 테스트 시나리오 설계 패턴

### 5.1 이동 테스트

```bash
# 시작 → 상태 확인 → 방향 전환 → 이동 → 상태 확인
cmux browser click "#btn-start"
cmux browser eval "JSON.stringify(window.__gameState.get())"
cmux browser press ArrowUp
cmux browser eval "window.__gameTick()"
cmux browser eval "JSON.stringify(window.__gameState.get())"
```

### 5.2 충돌 테스트 (벽)

```bash
# 벽까지 이동 → 충돌 확인
cmux browser eval "
  // 왼쪽 벽 근처로 이동
  window.__gameState.setSnakeBody([{x:1, y:10}, {x:2, y:10}, {x:3, y:10}]);
  window.__gameState.setSnakeDir({x:-1, y:0});
  window.__gameTick(); // x=0
  var s1 = window.__gameState.get();
  window.__gameTick(); // x=-1 → wall collision
  var s2 = window.__gameState.get();
  JSON.stringify({before: s1, after: s2});
"
```

### 5.3 충돌 테스트 (자기 몸)

```bash
# U턴하여 자기 몸에 충돌
cmux browser eval "
  window.__gameState.setSnakeBody([
    {x:5, y:5}, {x:6, y:5}, {x:7, y:5},
    {x:7, y:6}, {x:6, y:6}, {x:5, y:6},
  ]);
  window.__gameState.setSnakeDir({x:0, y:-1});
  window.__gameState.setFood({x:0, y:0});
  window.__gameTick(); // head tries {5,4} — no collision
  // ... 추가 틱으로 몸에 부딪히기 ...
"
```

### 5.4 아이템 획득 테스트

```bash
# 먹이 바로 앞에서 한 칸 이동 → 획득 확인
cmux browser eval "
  window.__gameState.setSnakeBody([{x:10, y:10}, {x:9, y:10}, {x:8, y:10}]);
  window.__gameState.setFood({x:11, y:10});
  window.__gameState.setScore(0);
  var before = window.__gameState.get();
  window.__gameTick();
  var after = window.__gameState.get();
  JSON.stringify({
    scoreChanged: before.score !== after.score,
    lenChanged: before.snakeLen !== after.snakeLen,
    newFood: after.food,
    before: before, after: after
  });
"
```

---

## 6. 시간 측정 디버깅

### 문제 진단: 명령 지연 확인

```bash
# 각 명령의 실제 소요 시간 측정
date +T.%3N; cmux browser click "#btn-start"; date +%T.%3N
date +%T.%3N; cmux browser eval "window.__gameState.get()"; date +%T.%3N
```

### 패턴
- `cmux browser click`: ~50-200ms
- `cmux browser eval`: ~50-200ms
- `cmux browser press`: ~50-200ms
- **연속 실행 시 각 명령마다 지연이 누적됨**

### 대응
- 자동 이동 게임: 수동 틱 패턴 사용 (지연 영향 제거)
- 정적 UI 테스트: 지연 영향 없음 (snapshot, get text 등 사용 가능)
- 시간 민감 테스트: 내부 상태 직접 설정으로 시간 스킵

---

## 7. Canvas 렌더링 테스트

### 문제
`cmux browser snapshot`은 DOM 트리만 읽으므로 **Canvas 내부 렌더링은 확인 불가**.

### 대응책

| 방법 | 가능 여부 | 비고 |
|------|-----------|------|
| `snapshot` | ❌ Canvas 내용 불가 | DOM 요소만 읽힘 |
| `screenshot` | ⚠️ 이미지로만 확인 | 모델이 이미지를 못 볼 수 있음 |
| `eval`로 상태 읽기 | ✅ 권장 | 내부 데이터로 간접 검증 |
| `eval`로 Canvas 데이터 추출 | ✅ 가능 | `getImageData()` 사용 |

### Canvas 픽셀 검증 (고급)

```bash
# 특정 좌표의 픽셀 색상 확인
cmux browser eval "
  var ctx = document.getElementById('game-canvas').getContext('2d');
  var pixel = ctx.getImageData(100, 100, 1, 1).data;
  JSON.stringify({r: pixel[0], g: pixel[1], b: pixel[2], a: pixel[3]});
"
```

---

## 8. 게임 개발 체크리스트 (범용)

### 설계 단계
- [ ] 게임 루프 방식 결정 (setInterval vs rAF)
- [ ] 수동 틱 함수 설계 (테스트용)
- [ ] 내부 상태 노출 인터페이스 설계 (테스트용)
- [ ] 상태 머신 정의 (menu → playing → gameover → ...)

### 구현 단계
- [ ] 게임 루프 시작/정지/재시작 로직
- [ ] 충돌 감지 (벽, 자기 몸, 오브젝트)
- [ ] 입력 처리 (키보드, 마우스, 터치)
- [ ] 점수/상태 관리
- [ ] 화면 전환 (메뉴 ↔ 게임 ↔ 게임오버 등)

### 테스트 단계
- [ ] 수동 틱으로 기본 이동 테스트
- [ ] 수동 틱으로 충돌 테스트 (벽, 자기 몸)
- [ ] 수동 틱으로 아이템 획득 테스트
- [ ] 내부 상태 강제 설정으로 엣지 케이스 테스트
- [ ] 게임 오버 → 재시작 사이클 테스트
- [ ] 자동 루프로 전환하여 실제 플레이 동작 확인

### 마무리
- [ ] 수동 틱 / 상태 노출 코드 제거 또는 비활성화
- [ ] 자동 루프 활성화 확인
- [ ] 최종 빌드 테스트

---

## 9. 게임 장르별 테스트 포인트

### 자동 이동형 (뱀, 테트리스, 슈팅)
- **수동 틱 필수** — 자동 이동 중 개입 불가
- 충돌 감지는 내부 상태 강제 설정으로 테스트
- 속도 변화 테스트 시 수동 틱 반복으로 시뮬레이션

### 턴제형 (바둑, 카드, 퍼즐)
- 수동 틱 불필요 — 플레이어 입력 후 상태 변경
- snapshot + eval 조합으로 충분히 테스트 가능

### 실시간 반응형 (플랫포머, 액션)
- 수동 틱 + 상태 노출 조합
- 충돌, 점프, 공격 등은 상태 강제 설정으로 테스트
- 물리 엔진이 있는 경우 delta time 클램프 필수

---

## 10. 요약

| 상황 | 추천 패턴 |
|------|-----------|
| 자동 이동 게임 | 수동 틱 + 내부 상태 노출 |
| 턴제 게임 | snapshot + eval |
| Canvas 렌더링 검증 | eval로 내부 상태 간접 검증 |
| 충돌 테스트 | 상태 강제 설정 + 수동 틱 |
| 엣지 케이스 | 상태 강제 설정으로 시나리오 구성 |
| 시간 민감 테스트 | 수동 틱으로 지연 영향 제거 |
| 최종 빌드 | 테스트 코드 제거, 자동 루프 활성화 |
