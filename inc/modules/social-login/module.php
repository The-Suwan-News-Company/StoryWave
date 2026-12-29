<?php
/**
 * 소셜 로그인: 구글 · 페이스북 · X · 애플 · 네이버 · 카카오 · 라인 (OAuth 2.0 / OpenID Connect)
 *
 * 설정은 테마 설정 → 추가 기능 → 소셜 로그인. 값은 옵션 'sw_social_login' 에 저장한다.
 * 시작: /sw-oauth/<제공자>/start   돌아오는 주소(제공자 콘솔에 등록): /sw-oauth/<제공자>/
 *
 * 안전 규칙
 *  - state 는 1회용이며 시작한 브라우저의 쿠키와 일치해야 한다.
 *  - 이메일이 같다는 이유의 자동 연결은 제공자가 확인한 이메일 + 글쓰기 권한 없는 계정에만 한다.
 *  - 2단계 인증을 쓰는 계정은 소셜 로그인으로 들어올 수 없다(2단계 인증을 건너뛰게 되므로).
 *  - 신규 가입은 설정에서 켠 경우에만 하며 항상 '구독자'로 만든다.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function sw_social_providers() {
    return array(
        'google'   => array( 'name' => '구글', 'color' => '#ffffff', 'text' => '#1f1f1f',
            'auth' => 'https://accounts.google.com/o/oauth2/v2/auth', 'token' => 'https://oauth2.googleapis.com/token',
            'user' => 'https://openidconnect.googleapis.com/v1/userinfo', 'scope' => 'openid email profile' ),
        'facebook' => array( 'name' => '페이스북', 'color' => '#1877f2', 'text' => '#ffffff',
            'auth' => 'https://www.facebook.com/v21.0/dialog/oauth', 'token' => 'https://graph.facebook.com/v21.0/oauth/access_token',
            'user' => 'https://graph.facebook.com/v21.0/me?fields=id,name,email', 'scope' => 'email,public_profile' ),
        'x'        => array( 'name' => 'X', 'color' => '#000000', 'text' => '#ffffff',
            'auth' => 'https://x.com/i/oauth2/authorize', 'token' => 'https://api.x.com/2/oauth2/token',
            'user' => 'https://api.x.com/2/users/me', 'scope' => 'users.read tweet.read' ),
        'apple'    => array( 'name' => '애플', 'color' => '#000000', 'text' => '#ffffff',
            'auth' => 'https://appleid.apple.com/auth/authorize', 'token' => 'https://appleid.apple.com/auth/token',
            'user' => '', 'scope' => 'name email' ),
        'naver'    => array( 'name' => '네이버', 'color' => '#03c75a', 'text' => '#ffffff',
            'auth' => 'https://nid.naver.com/oauth2.0/authorize', 'token' => 'https://nid.naver.com/oauth2.0/token',
            'user' => 'https://openapi.naver.com/v1/nid/me', 'scope' => '' ),
        'kakao'    => array( 'name' => '카카오', 'color' => '#fee500', 'text' => '#191600',
            'auth' => 'https://kauth.kakao.com/oauth/authorize', 'token' => 'https://kauth.kakao.com/oauth/token',
            'user' => 'https://kapi.kakao.com/v2/user/me', 'scope' => '' ),
        'line'     => array( 'name' => '라인', 'color' => '#06c755', 'text' => '#ffffff',
            'auth' => 'https://access.line.me/oauth2/v2.1/authorize', 'token' => 'https://api.line.me/oauth2/v2.1/token',
            'user' => 'https://api.line.me/v2/profile', 'scope' => 'profile openid' ),
    );
}

function sw_social_opt( $key ) {
    $all = get_option( 'sw_social_login', array() );
    return trim( (string) ( $all[ $key ] ?? '' ) );
}

function sw_social_ready( $p ) {
    if ( ! isset( sw_social_providers()[ $p ] ) || ! sw_social_opt( $p . '_on' ) || ! sw_social_opt( $p . '_id' ) ) return false;
    if ( 'apple' === $p ) return sw_social_opt( 'apple_team' ) && sw_social_opt( 'apple_key_id' ) && sw_social_opt( 'apple_key' );
    return 'kakao' === $p || '' !== sw_social_opt( $p . '_secret' ); // 카카오의 Client Secret 은 선택
}

function sw_social_callback_url( $p ) {
    return home_url( '/sw-oauth/' . $p . '/' );
}

/** '추가 기능' 화면의 카드 */
function sw_social_feature_card() {
    $fields = array(
        'sw_social_login.signup' => array( 'label' => '신규 가입', 'type' => 'check', 'text' => '소셜 계정으로 처음 온 방문자를 구독자로 가입시킴', 'default' => 0, 'help' => '끄면 프로필에서 계정을 연결해 둔 회원과, 확인된 이메일이 같은 구독자만 로그인할 수 있습니다.' ),
    );
    foreach ( sw_social_providers() as $p => $info ) {
        $k = 'sw_social_login.' . $p;
        $fields[ $k . '_on' ] = array( 'label' => $info['name'], 'type' => 'check', 'text' => $info['name'] . ' 로그인 사용', 'default' => 0, 'help' => '콘솔에 등록할 리디렉션(콜백) 주소: ' . sw_social_callback_url( $p ) );
        $fields[ $k . '_id' ] = array( 'label' => $info['name'] . ( 'apple' === $p ? ' Services ID' : ( 'kakao' === $p ? ' REST API 키' : ' Client ID' ) ), 'type' => 'text' );
        if ( 'apple' === $p ) {
            $fields[ $k . '_team' ]   = array( 'label' => '애플 Team ID', 'type' => 'text' );
            $fields[ $k . '_key_id' ] = array( 'label' => '애플 Key ID', 'type' => 'text' );
            $fields[ $k . '_key' ]    = array( 'label' => '애플 개인 키(.p8)', 'type' => 'textarea', 'help' => 'BEGIN PRIVATE KEY 줄부터 END 줄까지 그대로 붙여 넣습니다.' );
        } else {
            $fields[ $k . '_secret' ] = array( 'label' => $info['name'] . ' Client Secret', 'type' => 'password' );
        }
    }
    return array(
        'title'  => '소셜 로그인',
        'desc'   => '각 서비스 개발자 콘솔에서 앱을 만들고 키를 입력하세요. 로그인 화면에 버튼이 나옵니다. 숏코드: [sw_social_login]',
        'fields' => $fields,
    );
}

/* ── 버튼 ──────────────────────────────────────────────── */

function sw_social_buttons( $redirect = '' ) {
    $html = '';
    foreach ( sw_social_providers() as $p => $info ) {
        if ( ! sw_social_ready( $p ) ) continue;
        $url = home_url( '/sw-oauth/' . $p . '/start' );
        if ( $redirect ) $url = add_query_arg( 'redirect_to', rawurlencode( $redirect ), $url );
        $html .= '<a href="' . esc_url( $url ) . '" rel="nofollow" style="display:block;text-align:center;padding:10px;margin:0 0 8px;border:1px solid #dadce0;border-radius:6px;font-weight:600;text-decoration:none;background:' . $info['color'] . ';color:' . $info['text'] . '">' . esc_html( $info['name'] ) . '로 로그인</a>';
    }
    return $html ? '<div class="sw-social" style="margin:14px 0;clear:both">' . $html . '</div>' : '';
}

function sw_social_print_buttons() {
    $redirect = isset( $_GET['redirect_to'] ) && is_string( $_GET['redirect_to'] ) ? esc_url_raw( wp_unslash( $_GET['redirect_to'] ) ) : ''; // phpcs:ignore
    echo sw_social_buttons( $redirect ); // phpcs:ignore WordPress.Security.EscapeOutput -- 내부에서 이스케이프
}
add_action( 'login_form', 'sw_social_print_buttons' );
add_action( 'register_form', 'sw_social_print_buttons' );
add_filter( 'login_form_bottom', function ( $html ) { return $html . sw_social_buttons(); } );
add_shortcode( 'sw_social_login', function () { return is_user_logged_in() ? '' : sw_social_buttons( get_permalink() ?: '' ); } );

function sw_social_messages() {
    return array(
        'off'      => '사용할 수 없는 소셜 로그인입니다.',
        'state'    => '로그인 요청이 만료되었거나 올바르지 않습니다. 다시 시도해 주세요.',
        'cancel'   => '로그인이 취소되었습니다.',
        'provider' => '소셜 서비스에서 계정 정보를 받지 못했습니다. 잠시 후 다시 시도해 주세요.',
        'exists'   => '같은 이메일의 계정이 있습니다. 기존 방법으로 로그인한 뒤 프로필에서 소셜 계정을 연결해 주세요.',
        'nosignup' => '연결된 계정이 없습니다. 기존 계정으로 로그인한 뒤 프로필에서 소셜 계정을 연결해 주세요.',
        'twofa'    => '2단계 인증을 사용하는 계정은 아이디와 비밀번호로 로그인해 주세요.',
        'blocked'  => '이 계정은 현재 로그인할 수 없습니다.',
        'taken'    => '이 소셜 계정은 이미 다른 회원에게 연결되어 있습니다.',
    );
}

add_filter( 'login_message', function ( $message ) {
    $m = sw_social_messages()[ sanitize_key( $_GET['sw_social_err'] ?? '' ) ] ?? ''; // phpcs:ignore
    return $m ? $message . '<div id="login_error" class="notice notice-error"><p>' . esc_html( $m ) . '</p></div>' : $message;
} );

/* ── OAuth 흐름 ────────────────────────────────────────── */

function sw_social_fail( $code ) {
    wp_safe_redirect( add_query_arg( 'sw_social_err', $code, wp_login_url() ) );
    exit;
}

function sw_social_b64( $raw ) {
    return rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' );
}

/** 애플은 비밀키로 서명한 JWT(ES256)를 client_secret 으로 요구한다. */
function sw_social_apple_secret() {
    $head = sw_social_b64( wp_json_encode( array( 'alg' => 'ES256', 'kid' => sw_social_opt( 'apple_key_id' ) ) ) );
    $body = sw_social_b64( wp_json_encode( array( 'iss' => sw_social_opt( 'apple_team' ), 'iat' => time(), 'exp' => time() + 300, 'aud' => 'https://appleid.apple.com', 'sub' => sw_social_opt( 'apple_id' ) ) ) );
    $key  = openssl_pkey_get_private( sw_social_opt( 'apple_key' ) );
    if ( ! $key || ! openssl_sign( $head . '.' . $body, $der, $key, OPENSSL_ALGO_SHA256 ) ) return '';
    // DER(SEQUENCE{INTEGER r, INTEGER s}) → JWT 형식인 r||s 64바이트
    $pos = 2 + ( ord( $der[1] ) & 0x80 ? ord( $der[1] ) & 0x7f : 0 );
    $out = '';
    for ( $i = 0; $i < 2; $i++ ) {
        $len  = ord( $der[ $pos + 1 ] );
        $out .= str_pad( ltrim( substr( $der, $pos + 2, $len ), "\0" ), 32, "\0", STR_PAD_LEFT );
        $pos += 2 + $len;
    }
    return $head . '.' . $body . '.' . sw_social_b64( $out );
}

function sw_social_cookie( $value, $expires, $cross_site ) {
    // 애플은 다른 사이트에서 POST 로 돌아오므로 SameSite=None 이어야 쿠키가 실린다.
    setcookie( 'sw_oauth_state', $value, array( 'expires' => $expires, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => $cross_site ? 'None' : 'Lax' ) );
}

function sw_social_auth_url( $p, $state, $data ) {
    $info = sw_social_providers()[ $p ];
    $args = array( 'response_type' => 'code', 'client_id' => sw_social_opt( $p . '_id' ), 'redirect_uri' => sw_social_callback_url( $p ), 'state' => $state );
    if ( $info['scope'] ) $args['scope'] = $info['scope'];
    if ( 'x' === $p ) {
        $args['code_challenge']        = sw_social_b64( hash( 'sha256', $data['verifier'], true ) );
        $args['code_challenge_method'] = 'S256';
    }
    if ( 'apple' === $p ) $args += array( 'response_mode' => 'form_post', 'nonce' => $data['nonce'] );
    return $info['auth'] . '?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
}

function sw_social_start( $p ) {
    if ( ! sw_social_ready( $p ) ) sw_social_fail( 'off' );
    $link = 0;
    if ( isset( $_GET['link'] ) ) { // 로그인한 회원의 계정 연결
        if ( ! is_user_logged_in() || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'sw_social_link_' . $p ) ) sw_social_fail( 'state' );
        $link = get_current_user_id();
    } elseif ( is_user_logged_in() ) {
        wp_safe_redirect( home_url( '/' ) );
        exit;
    }
    $state = bin2hex( random_bytes( 24 ) );
    $data  = array(
        'provider' => $p, 'link' => $link,
        'verifier' => sw_social_b64( random_bytes( 48 ) ), 'nonce' => bin2hex( random_bytes( 16 ) ),
        'redirect' => wp_validate_redirect( esc_url_raw( wp_unslash( $_GET['redirect_to'] ?? '' ) ), home_url( '/' ) ),
    );
    set_transient( 'sw_oauth_' . $state, $data, 10 * MINUTE_IN_SECONDS );
    sw_social_cookie( $state, time() + 600, 'apple' === $p );
    wp_redirect( sw_social_auth_url( $p, $state, $data ) );
    exit;
}

function sw_social_json( $response ) {
    if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) >= 300 ) return null;
    $json = json_decode( wp_remote_retrieve_body( $response ), true );
    return is_array( $json ) ? $json : null;
}

/** 인증 코드 → array( id, email, verified, name ) 또는 null */
function sw_social_fetch_profile( $p, $code, $data, $state ) {
    $info = sw_social_providers()[ $p ];
    $body = array( 'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => sw_social_callback_url( $p ), 'client_id' => sw_social_opt( $p . '_id' ) );
    $head = array( 'Accept' => 'application/json' );
    $secret = 'apple' === $p ? sw_social_apple_secret() : sw_social_opt( $p . '_secret' );
    if ( 'x' === $p ) {
        $body['code_verifier'] = $data['verifier'];
        $head['Authorization'] = 'Basic ' . base64_encode( rawurlencode( sw_social_opt( 'x_id' ) ) . ':' . rawurlencode( $secret ) );
    } elseif ( '' !== $secret ) {
        $body['client_secret'] = $secret;
    }
    if ( 'naver' === $p ) $body['state'] = $state;
    $token = sw_social_json( wp_remote_post( $info['token'], array( 'timeout' => 10, 'headers' => $head, 'body' => $body ) ) );
    if ( ! $token || empty( $token['access_token'] ) ) return null;

    if ( 'apple' === $p ) {
        // 토큰 주소에서 TLS 로 직접 받은 id_token 이므로 발급자·대상·만료·nonce 를 확인한다.
        $parts  = explode( '.', (string) ( $token['id_token'] ?? '' ) );
        $claims = 3 === count( $parts ) ? json_decode( (string) base64_decode( strtr( $parts[1], '-_', '+/' ) ), true ) : null;
        if ( ! $claims || 'https://appleid.apple.com' !== ( $claims['iss'] ?? '' ) || sw_social_opt( 'apple_id' ) !== ( $claims['aud'] ?? '' )
            || (int) ( $claims['exp'] ?? 0 ) < time() || ! hash_equals( $data['nonce'], (string) ( $claims['nonce'] ?? '' ) ) ) return null;
        $posted = json_decode( (string) wp_unslash( $_POST['user'] ?? '' ), true ); // 이름은 첫 동의 때만 온다 // phpcs:ignore
        return array(
            'id' => (string) ( $claims['sub'] ?? '' ), 'email' => (string) ( $claims['email'] ?? '' ),
            'verified' => in_array( $claims['email_verified'] ?? false, array( true, 'true' ), true ),
            'name' => trim( ( $posted['name']['lastName'] ?? '' ) . ( $posted['name']['firstName'] ?? '' ) ),
        );
    }

    $u = sw_social_json( wp_remote_get( $info['user'], array( 'timeout' => 10, 'headers' => array( 'Authorization' => 'Bearer ' . $token['access_token'] ) ) ) );
    if ( ! $u ) return null;
    switch ( $p ) {
        case 'google':
            return array( 'id' => (string) ( $u['sub'] ?? '' ), 'email' => $u['email'] ?? '', 'verified' => ! empty( $u['email_verified'] ), 'name' => $u['name'] ?? '' );
        case 'kakao':
            $a = $u['kakao_account'] ?? array();
            return array( 'id' => (string) ( $u['id'] ?? '' ), 'email' => $a['email'] ?? '', 'verified' => ! empty( $a['is_email_valid'] ) && ! empty( $a['is_email_verified'] ), 'name' => $a['profile']['nickname'] ?? '' );
        case 'naver':
            $r = $u['response'] ?? array();
            return array( 'id' => (string) ( $r['id'] ?? '' ), 'email' => $r['email'] ?? '', 'verified' => false, 'name' => ( $r['nickname'] ?? '' ) ?: ( $r['name'] ?? '' ) );
        case 'x':
            return array( 'id' => (string) ( $u['data']['id'] ?? '' ), 'email' => '', 'verified' => false, 'name' => $u['data']['name'] ?? '' );
        case 'line':
            return array( 'id' => (string) ( $u['userId'] ?? '' ), 'email' => '', 'verified' => false, 'name' => $u['displayName'] ?? '' );
    }
    return array( 'id' => (string) ( $u['id'] ?? '' ), 'email' => $u['email'] ?? '', 'verified' => false, 'name' => $u['name'] ?? '' ); // facebook
}

function sw_social_meta_key( $p ) {
    return 'sw_social_' . $p . '_id';
}

/** 프로필에 해당하는 회원을 찾거나 만든다. 실패하면 오류 코드(문자열). */
function sw_social_resolve_user( $p, array $profile ) {
    $found = get_users( array( 'meta_key' => sw_social_meta_key( $p ), 'meta_value' => $profile['id'], 'number' => 1 ) );
    if ( $found ) return $found[0];

    $email = sanitize_email( $profile['email'] );
    $same  = $email ? get_user_by( 'email', $email ) : false;
    if ( $same ) {
        if ( ! $profile['verified'] || user_can( $same, 'edit_posts' ) ) return 'exists';
        update_user_meta( $same->ID, sw_social_meta_key( $p ), $profile['id'] );
        return $same;
    }
    if ( ! sw_social_opt( 'signup' ) ) return 'nosignup';

    $name = sanitize_text_field( $profile['name'] );
    $id   = wp_insert_user( array(
        'user_login'   => $p . '_' . substr( hash( 'sha256', $profile['id'] . wp_salt() ), 0, 12 ),
        'user_pass'    => wp_generate_password( 40 ),
        'user_email'   => $profile['verified'] ? $email : '',
        'display_name' => '' !== $name ? $name : sw_social_providers()[ $p ]['name'] . ' 회원',
        'nickname'     => $name,
        'role'         => 'subscriber',
    ) );
    if ( is_wp_error( $id ) ) return 'provider';
    update_user_meta( $id, sw_social_meta_key( $p ), $profile['id'] );
    return get_userdata( $id );
}

function sw_social_callback( $p ) {
    if ( ! sw_social_ready( $p ) ) sw_social_fail( 'off' );
    $in    = wp_unslash( 'apple' === $p ? $_POST : $_GET ); // phpcs:ignore -- state 로 검증
    $state = is_string( $in['state'] ?? null ) && preg_match( '/^[a-f0-9]{48}$/', $in['state'] ) ? $in['state'] : '';
    $data  = $state ? get_transient( 'sw_oauth_' . $state ) : false;
    if ( ! $data || $data['provider'] !== $p || ! hash_equals( $state, (string) ( $_COOKIE['sw_oauth_state'] ?? '' ) ) ) sw_social_fail( 'state' );
    delete_transient( 'sw_oauth_' . $state ); // 1회용
    sw_social_cookie( '', time() - 3600, 'apple' === $p );
    if ( empty( $in['code'] ) || ! is_string( $in['code'] ) ) sw_social_fail( 'cancel' );

    $profile = sw_social_fetch_profile( $p, $in['code'], $data, $state );
    if ( ! $profile || '' === $profile['id'] ) sw_social_fail( 'provider' );

    if ( $data['link'] ) {
        $other = get_users( array( 'meta_key' => sw_social_meta_key( $p ), 'meta_value' => $profile['id'], 'number' => 1, 'fields' => 'ID' ) );
        if ( $other && (int) $other[0] !== $data['link'] ) sw_social_fail( 'taken' );
        update_user_meta( $data['link'], sw_social_meta_key( $p ), $profile['id'] );
        wp_safe_redirect( admin_url( 'profile.php#sw-social' ) );
        exit;
    }

    $user = sw_social_resolve_user( $p, $profile );
    if ( is_string( $user ) ) sw_social_fail( $user );
    if ( class_exists( 'Two_Factor_Core' ) && Two_Factor_Core::is_user_using_two_factor( $user->ID ) ) sw_social_fail( 'twofa' );
    // 회원 승인·차단 플러그인(WP-Members 등)의 검사를 그대로 거친다.
    if ( is_wp_error( apply_filters( 'wp_authenticate_user', $user, '' ) ) ) sw_social_fail( 'blocked' );

    wp_set_current_user( $user->ID );
    wp_set_auth_cookie( $user->ID, false );
    do_action( 'wp_login', $user->user_login, $user );
    wp_safe_redirect( $data['redirect'] );
    exit;
}

add_action( 'init', function () {
    $path = (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ); // phpcs:ignore
    $base = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' ) . '/sw-oauth/';
    if ( 0 !== strpos( $path, $base ) || ! preg_match( '#^([a-z]+)(/start)?/?$#', substr( $path, strlen( $base ) ), $m ) ) return;
    if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
    nocache_headers();
    if ( ! empty( $m[2] ) ) sw_social_start( $m[1] );
    sw_social_callback( $m[1] );
}, 20 );

/* ── 프로필: 계정 연결 ─────────────────────────────────── */

add_action( 'show_user_profile', function ( $user ) {
    $rows = '';
    foreach ( sw_social_providers() as $p => $info ) {
        $linked = (bool) get_user_meta( $user->ID, sw_social_meta_key( $p ), true );
        if ( $linked ) {
            $url   = wp_nonce_url( admin_url( 'admin-post.php?action=sw_social_unlink&provider=' . $p ), 'sw_social_unlink_' . $p );
            $rows .= '<tr><th>' . esc_html( $info['name'] ) . '</th><td>연결됨 · <a href="' . esc_url( $url ) . '">연결 해제</a></td></tr>';
        } elseif ( sw_social_ready( $p ) ) {
            $url   = wp_nonce_url( home_url( '/sw-oauth/' . $p . '/start?link=1' ), 'sw_social_link_' . $p );
            $rows .= '<tr><th>' . esc_html( $info['name'] ) . '</th><td><a class="button" href="' . esc_url( $url ) . '">계정 연결</a></td></tr>';
        }
    }
    if ( $rows ) echo '<h2 id="sw-social">소셜 로그인</h2><table class="form-table">' . $rows . '</table>'; // phpcs:ignore
} );

add_action( 'admin_post_sw_social_unlink', function () {
    $p = sanitize_key( $_GET['provider'] ?? '' );
    check_admin_referer( 'sw_social_unlink_' . $p );
    if ( isset( sw_social_providers()[ $p ] ) ) delete_user_meta( get_current_user_id(), sw_social_meta_key( $p ) );
    wp_safe_redirect( admin_url( 'profile.php#sw-social' ) );
    exit;
} );
