# AGENTS.md — StoryWave

StoryWave 테마를 고치는 사람과 코딩 에이전트를 위한 안내 문서입니다.

## 프로젝트 개요

- Laravel 기반 뉴스 솔루션(LaraPress)의 연장선에서 만든 워드프레스 뉴스 테마입니다. 이전 이름은 SuwanPress / LaraPress입니다.
- 한국 인터넷신문에 필요한 법정 고지 정보, 뉴스형 레이아웃, 검색엔진·AI 검색 대응을 목표로 합니다.
- 라이선스: GPL v2 or later (`inc/modules/newsrankey-feed/LICENSE` 참고)
- 기술: PHP(워드프레스), Tailwind CSS(CDN), 설정 화면은 워드프레스 Settings / Customizer 정의를 함께 사용

## 주요 파일 구조

```
sw-theme/
├── style.css                  테마 헤더(Version, Tags)
├── screenshot.jpg             테마 썸네일 (1200×900)
├── functions.php              훅 등록, 메뉴·커스터마이저·스킨 처리, inc/ 로드
├── header.php, footer.php     머리말·꼬리말 (스킨별 분기, 법정 고지)
├── index.php                  홈·목록 화면
├── single.php                 기사 화면
├── archive.php, search.php, comments.php
├── assets/
│   ├── css/, js/              설정 화면·위젯 편집·카카오 공유·템플릿 블록
│   └── icons/, menu-icons/, plugin-icons/   SVG 아이콘
└── inc/
    ├── theme-settings-page.php      알림판 "테마 설정"
    ├── theme-settings-features.php  "추가 기능" 탭 (모듈 설정)
    ├── customize-controls.php       커스터마이저 커스텀 컨트롤
    ├── template-editor.php          템플릿 편집, 밀어서 편집
    ├── template-render.php          적용한 템플릿 출력
    ├── layout-preview.php           레이아웃 미리보기 (?sw_skin=)
    ├── multilang.php                다국어 콘텐츠 (?lang=)
    ├── engagement.php               많이 본 뉴스·인기 검색어·기자 순위·공유 집계
    ├── seo.php                      메타태그·오픈그래프·로봇 접근
    ├── splash.php                   스플래시 화면
    ├── kakao-share.php              카카오톡 공유
    ├── license.php                  라이선스 서버 인증
    ├── admin-menu-order.php         관리자 메뉴 정렬
    ├── plugin-names.php             플러그인·메뉴 표시 이름
    ├── plugin-icons.php, icons.php  아이콘
    └── modules/
        ├── loader.php               모듈 로더
        ├── social-login/            소셜 로그인 (functions.php 에서 직접 로드)
        ├── coda-summary/            AI 3줄 요약
        ├── naver-openmain/          네이버 오픈메인 버튼
        ├── newsrankey-feed/         뉴스랭키 송출 피드
        ├── pixabay-background/      배경 이미지
        ├── poll/                    설문조사
        ├── shorturl/                주소 단축 (YOURLS 본체는 별도)
        ├── stock-widget/            주식 차트
        ├── top-banner/              상단 배너
        └── under-construction/      공사중 페이지
```

## 관련 코드 (이 저장소 밖)

- 자식 테마 `sw-theme-child`: AI랩 스킨(`skins/ailab/`), 레이아웃 체험 버튼(`inc/layout-switcher.php`)
- 게시판 플러그인 `sw-board`: 게시판별 DB 테이블, 숏코드 `[swboard slug="..."]`, `mode` 파라미터로 목록·읽기·쓰기 전환

## 구조 메모

- 레이아웃 스킨: `swn-style`, `newyorktimes-style`, `basic`, `amber-journal`, `ailab`(구현은 자식 테마). 저장값은 `sw_layout_style`.
- 메뉴 위치: `top-menu`, `primary-menu`, `footer-menu-1`, `footer-menu-2`, `footer-menu-3`
- 함수·옵션 접두어는 `sw_` 입니다.

## 작업할 때

- 고친 PHP 파일은 `php -l` 로 문법을 확인합니다.
- API 키, 비밀번호, 개인정보를 코드나 문서에 넣지 않습니다.
- 파일을 추가하거나 옮기면 이 문서의 파일 구조도 함께 고칩니다.
