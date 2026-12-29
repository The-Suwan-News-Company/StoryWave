/* sw/original 블록 — 기존 화면의 구역을 편집기 안에서 실제 모양으로 미리 보여 준다. */
(function (wp, cfg) {
    'use strict';
    var el = wp.element.createElement, useState = wp.element.useState, useEffect = wp.element.useEffect, useRef = wp.element.useRef;
    var page = null;

    function load() {
        if (!page) page = fetch(cfg.preview, { credentials: 'same-origin' }).then(function (r) { return r.text(); });
        return page;
    }
    function between(html, a, b) {
        var i = html.indexOf(a);
        if (i < 0) return '';
        var j = html.indexOf(b, i + a.length);
        return j < 0 ? '' : html.slice(i + a.length, j);
    }
    function documentFor(html, part) {
        var head = between(html, '<head>', '</head>');
        var bodyTag = (html.match(/<body[^>]*>/) || ['<body>'])[0];
        var body;
        if (part === 'header') {
            body = between(html, '<!--sw-part:header-->', '<!--/sw-part:header-->');
        } else if (part === 'content') {
            body = between(html, '<!--sw-part:content-->', '<!--/sw-part:content-->');
        } else {
            var secs = between(html, '<!--sw-sec:begin-->', '<!--sw-sec:end-->');
            var sec = secs.split('<!--sw-sec:' + part + '-->')[1];
            if (sec === undefined) return '';
            sec = sec.split('<!--sw-sec:')[0];
            if (!sec.trim()) return '';
            // 구역이 들어 있는 컨테이너(main > div)를 함께 감싸야 스타일이 같아진다.
            var open = (between(html, '<!--sw-part:content-->', '<!--sw-sec:begin-->').match(/<main[\s\S]*?<div[^>]*>/) || [''])[0];
            body = open ? open + sec + '</div></main>' : sec;
        }
        body = body.replace(/<script\b[\s\S]*?<\/script>/gi, '');
        if (!body.trim()) return '';
        return '<!DOCTYPE html><html><head>' + head + '<style>html,body{margin:0!important;min-height:0!important}</style></head>' + bodyTag + body + '</body></html>';
    }

    function Preview(props) {
        var state = useState(null), doc = state[0], setDoc = state[1];
        var hState = useState(120), height = hState[0], setHeight = hState[1];
        var frame = useRef();
        useEffect(function () {
            var alive = true;
            load().then(function (html) { if (alive) setDoc(documentFor(html, props.part)); })
                  .catch(function () { if (alive) setDoc(''); });
            return function () { alive = false; };
        }, [props.part]);
        useEffect(function () {
            var t = setInterval(function () {
                var d = frame.current && frame.current.contentDocument;
                if (d && d.body) setHeight(Math.max(60, d.body.scrollHeight));
            }, 700);
            return function () { clearInterval(t); };
        }, []);
        if (doc === null) return el('p', null, '미리보기를 불러오는 중…');
        if (!doc) return el('p', { style: { color: '#64748b' } }, '지금은 이 구역에 표시할 내용이 없습니다.');
        return el('iframe', { ref: frame, srcDoc: doc, title: props.part, tabIndex: -1, style: { width: '100%', height: height, border: 0, pointerEvents: 'none', display: 'block' } });
    }

    wp.blocks.registerBlockType('sw/original', {
        apiVersion: 3,
        title: '기존 화면 구역',
        description: '지금 테마가 출력하는 구역입니다. 빼면 화면에서 사라집니다(헤더를 빼면 메뉴·로그인 창도 함께 사라집니다).',
        icon: 'layout',
        category: 'theme',
        attributes: { part: { type: 'string', default: Object.keys(cfg.parts)[0] } },
        supports: { html: false, customClassName: false },
        edit: function (props) {
            var part = props.attributes.part;
            var options = Object.keys(cfg.parts).map(function (k) { return { value: k, label: cfg.parts[k] }; });
            return el('div', wp.blockEditor.useBlockProps({ style: { outline: '1px dashed #94a3b8' } }),
                el(wp.blockEditor.InspectorControls, null,
                    el(wp.components.PanelBody, { title: '구역' },
                        el(wp.components.SelectControl, { label: '표시할 구역', value: part, options: options, onChange: function (v) { props.setAttributes({ part: v }); } }))),
                el('div', { style: { fontSize: 12, padding: '2px 8px', background: '#e2e8f0', color: '#334155' } }, '기존 화면: ' + (cfg.parts[part] || part)),
                el(Preview, { key: part, part: part }));
        },
        save: function () { return null; }
    });
})(window.wp, window.swTpl);
