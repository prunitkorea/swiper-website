<?php
// 수정: 2026-12-20 신규 작성 - 관리자 메뉴 '현황' 등록
/**
 * adm/admin.menu.php 가 admin.menu[숫자3자리].php 파일을 자동으로 읽어 들입니다.
 * 별도 상단 메뉴 대신 게시판관리 메뉴 안에 넣으려면 이 파일 대신
 * adm/admin.menu300.php 의 $menu['menu300'] 배열에 아래 한 줄을 추가하세요.
 *   array('300950', '게시판/데이터 현황', G5_ADMIN_URL.'/stats_dashboard.php', 'stats_dashboard'),
 * 그리고 stats_dashboard.php 의 $sub_menu 를 '300950' 으로 바꾸면 됩니다.
 */
if (!defined('_GNUBOARD_')) exit; // 개별 페이지 접근 불가

$menu['menu950'] = array(
    array('950000', '현황', G5_ADMIN_URL.'/stats_dashboard.php', 'dashboard'),
    array('950100', '게시판/데이터 현황', G5_ADMIN_URL.'/stats_dashboard.php', 'stats_dashboard'),
);
