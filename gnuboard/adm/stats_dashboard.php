<?php
// 수정: 2026-12-20 신규 작성 - 게시판별 게시글 수량 / data 폴더 용량 현황 대시보드
/**
 * 설치: 이 파일을 그누보드 adm/ 폴더에 복사하고 admin.menu950.php 를 함께 복사합니다.
 * PHP 7.0 ~ 8.4 호환
 */
$sub_menu = '950100';
include_once('./_common.php');

if (function_exists('auth_check_menu')) {
    auth_check_menu($auth, $sub_menu, 'r');
} else {
    auth_check($auth[$sub_menu], 'r');
}

@set_time_limit(0);

$g5['title'] = '게시판/데이터 현황';
include_once('./admin.head.php');

/* ---------------------------------------------------------------
 * 공용 함수 (접두어 sd_ 로 충돌 방지)
 * ------------------------------------------------------------- */
if (!function_exists('sd_h')) {
    function sd_h($str)
    {
        return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('sd_format_bytes')) {
    function sd_format_bytes($bytes, $precision = 1)
    {
        $units = array('B', 'KB', 'MB', 'GB', 'TB');
        $bytes = max((float)$bytes, 0);
        $pow   = $bytes > 0 ? (int)floor(log($bytes, 1024)) : 0;
        $pow   = min($pow, count($units) - 1);
        $bytes = $bytes / pow(1024, $pow);
        return number_format($bytes, $pow ? $precision : 0).' '.$units[$pow];
    }
}

if (!function_exists('sd_dir_size')) {
    // 하위 폴더 포함 총 용량과 파일 수를 반환 (심볼릭 링크는 따라가지 않음)
    function sd_dir_size($path)
    {
        $size  = 0;
        $files = 0;
        if (!is_dir($path) || is_link($path)) {
            return array($size, $files);
        }
        try {
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY,
                RecursiveIteratorIterator::CATCH_GET_CHILD
            );
            foreach ($it as $f) {
                try {
                    if ($f->isFile()) {
                        $size += $f->getSize();
                        $files++;
                    }
                } catch (Exception $e) {
                    // 깨진 링크, 권한 없는 파일은 건너뜀
                }
            }
        } catch (Exception $e) {
            // 접근 불가 폴더
        }
        return array($size, $files);
    }
}

if (!function_exists('sd_cache_path')) {
    function sd_cache_path($key)
    {
        $cache_dir = G5_DATA_PATH.'/cache';
        if (!is_dir($cache_dir)) {
            @mkdir($cache_dir, G5_DIR_PERMISSION);
            @chmod($cache_dir, G5_DIR_PERMISSION);
        }
        return $cache_dir.'/stats_dashboard.'.md5($key).'.json';
    }
}

if (!function_exists('sd_scan_dir')) {
    /**
     * 지정 폴더 바로 아래의 폴더 목록을 용량과 함께 반환
     * 결과는 data/cache 에 JSON 으로 저장 (기본 10분 유지)
     */
    function sd_scan_dir($target, $cache_key, $refresh = false, $ttl = 600)
    {
        $cache_file = sd_cache_path($cache_key);

        if (!$refresh && is_file($cache_file) && (time() - filemtime($cache_file)) < $ttl) {
            $json = @file_get_contents($cache_file);
            $data = $json ? json_decode($json, true) : null;
            if (is_array($data) && isset($data['dirs'])) {
                return $data;
            }
        }

        $result = array(
            'scanned_at' => time(),
            'dirs'       => array(),
            'loose'      => array('size' => 0, 'files' => 0),
            'total'      => array('size' => 0, 'files' => 0),
        );

        if (is_dir($target)) {
            $entries = @scandir($target);
            if ($entries) {
                foreach ($entries as $entry) {
                    if ($entry === '.' || $entry === '..') {
                        continue;
                    }
                    $full = $target.'/'.$entry;
                    if (is_dir($full)) {
                        list($size, $files) = sd_dir_size($full);
                        $result['dirs'][] = array(
                            'name'     => $entry,
                            'size'     => $size,
                            'files'    => $files,
                            'modified' => @filemtime($full),
                            'link'     => is_link($full),
                        );
                        $result['total']['size']  += $size;
                        $result['total']['files'] += $files;
                    } elseif (is_file($full)) {
                        $fsize = (int)@filesize($full);
                        $result['loose']['size']  += $fsize;
                        $result['loose']['files']++;
                        $result['total']['size']  += $fsize;
                        $result['total']['files']++;
                    }
                }
            }
        }

        usort($result['dirs'], function ($a, $b) {
            if ($a['size'] == $b['size']) {
                return strcmp($a['name'], $b['name']);
            }
            return ($a['size'] > $b['size']) ? -1 : 1;
        });

        @file_put_contents($cache_file, json_encode($result));
        @chmod($cache_file, G5_FILE_PERMISSION);

        return $result;
    }
}

if (!function_exists('sd_sort_link')) {
    function sd_sort_link($self_url, $key, $label, $cur_sort, $cur_order, $dir)
    {
        $next_order = ($cur_sort === $key && $cur_order === 'desc') ? 'asc' : 'desc';
        $params = array('sort' => $key, 'order' => $next_order);
        if ($dir !== '') {
            $params['dir'] = $dir;
        }
        $url  = $self_url.'?'.http_build_query($params);
        $mark = '';
        if ($cur_sort === $key) {
            $mark = $cur_order === 'desc' ? ' <span aria-hidden="true">▼</span>' : ' <span aria-hidden="true">▲</span>';
        }
        return '<a href="'.sd_h($url).'">'.sd_h($label).$mark.'</a>';
    }
}

if (!function_exists('sd_aria_sort')) {
    function sd_aria_sort($key, $cur_sort, $cur_order)
    {
        if ($cur_sort !== $key) {
            return '';
        }
        return ' aria-sort="'.($cur_order === 'asc' ? 'ascending' : 'descending').'"';
    }
}

/* ---------------------------------------------------------------
 * 요청 파라미터
 * ------------------------------------------------------------- */
$refresh = isset($_GET['refresh']) && $_GET['refresh'] == '1';

$sort_allow = array('posts', 'comments', 'total', 'files', 'fsize', 'dsize', 'name');
$sort  = isset($_GET['sort']) && in_array($_GET['sort'], $sort_allow, true) ? $_GET['sort'] : 'posts';
$order = isset($_GET['order']) && $_GET['order'] === 'asc' ? 'asc' : 'desc';

// data 하위 경로 (예: file, file/notice) - 문자 제한 및 상위 경로 이동 차단
$dir = isset($_GET['dir']) ? (string)$_GET['dir'] : '';
$dir = str_replace('\\', '/', $dir);
$dir = preg_replace('#[^0-9A-Za-z_\-\./]#', '', $dir);
$dir = trim($dir, '/');
if (strpos($dir, '..') !== false) {
    $dir = '';
}

$data_base = rtrim(G5_DATA_PATH, '/');
$data_dir  = $dir !== '' ? $data_base.'/'.$dir : $data_base;
$real_base = realpath($data_base);
$real_dir  = realpath($data_dir);
if ($real_base === false || $real_dir === false || strpos($real_dir, $real_base) !== 0 || !is_dir($real_dir)) {
    $dir      = '';
    $data_dir = $data_base;
}

$self_url = G5_ADMIN_URL.'/stats_dashboard.php';

/* ---------------------------------------------------------------
 * 1. 게시판별 게시글/댓글/첨부파일 수량
 * ------------------------------------------------------------- */
$boards = array();
$board_totals = array('posts' => 0, 'comments' => 0, 'total' => 0, 'files' => 0, 'fsize' => 0, 'dsize' => 0);

// data/file 하위 게시판 폴더 용량 (캐시 사용)
$file_scan  = sd_scan_dir($data_base.'/file', 'file', $refresh);
$file_sizes = array();
foreach ($file_scan['dirs'] as $d) {
    $file_sizes[$d['name']] = $d['size'];
}

$sql = " select b.bo_table, b.bo_subject, b.gr_id, g.gr_subject
            from {$g5['board_table']} b
            left join {$g5['group_table']} g on b.gr_id = g.gr_id
            order by g.gr_order, g.gr_id, b.bo_order, b.bo_table ";
$res = sql_query($sql);

while ($row = sql_fetch_array($res)) {
    $bo_table    = $row['bo_table'];
    $write_table = $g5['write_prefix'].$bo_table;

    $cnt = sql_fetch(" select count(*) as total,
                              sum(case when wr_is_comment = 0 then 1 else 0 end) as posts,
                              sum(case when wr_is_comment = 1 then 1 else 0 end) as comments
                         from {$write_table} ", false);

    $exists = is_array($cnt) && isset($cnt['total']);

    $file = sql_fetch(" select count(*) as cnt, sum(bf_filesize) as fsize
                          from {$g5['board_file_table']}
                         where bo_table = '".sql_real_escape_string($bo_table)."' ", false);

    $item = array(
        'bo_table'   => $bo_table,
        'bo_subject' => $row['bo_subject'],
        'gr_subject' => isset($row['gr_subject']) ? $row['gr_subject'] : '',
        'exists'     => $exists,
        'posts'      => $exists ? (int)$cnt['posts'] : 0,
        'comments'   => $exists ? (int)$cnt['comments'] : 0,
        'total'      => $exists ? (int)$cnt['total'] : 0,
        'files'      => is_array($file) ? (int)$file['cnt'] : 0,
        'fsize'      => is_array($file) ? (int)$file['fsize'] : 0,
        'dsize'      => isset($file_sizes[$bo_table]) ? (int)$file_sizes[$bo_table] : 0,
    );

    foreach ($board_totals as $k => $v) {
        $board_totals[$k] += $item[$k];
    }
    $boards[] = $item;
}

usort($boards, function ($a, $b) use ($sort, $order) {
    if ($sort === 'name') {
        $r = strcmp($a['bo_table'], $b['bo_table']);
    } else {
        $r = ($a[$sort] == $b[$sort]) ? strcmp($a['bo_table'], $b['bo_table']) : (($a[$sort] < $b[$sort]) ? -1 : 1);
    }
    return $order === 'asc' ? $r : -$r;
});

$max_posts = 0;
foreach ($boards as $b) {
    if ($b['posts'] > $max_posts) {
        $max_posts = $b['posts'];
    }
}

/* ---------------------------------------------------------------
 * 2. data 폴더 용량 (현재 경로 기준, 하위 폴더 용량순)
 * ------------------------------------------------------------- */
$scan     = sd_scan_dir($data_dir, ($dir !== '' ? $dir : '__root__'), $refresh);
$max_size = 0;
foreach ($scan['dirs'] as $d) {
    if ($d['size'] > $max_size) {
        $max_size = $d['size'];
    }
}

// data 전체 용량은 루트 스캔 결과에서 가져옴 (현재 경로가 루트가 아니면 별도 조회)
$root_scan  = ($dir === '') ? $scan : sd_scan_dir($data_base, '__root__', $refresh);
$data_total = $root_scan['total']['size'];

$disk_free  = @disk_free_space($data_base);
$disk_total = @disk_total_space($data_base);

// 경로 이동용 링크
$crumbs = array();
if ($dir !== '') {
    $acc = '';
    foreach (explode('/', $dir) as $seg) {
        $acc = $acc === '' ? $seg : $acc.'/'.$seg;
        $crumbs[] = array('name' => $seg, 'dir' => $acc);
    }
}

$member_count = sql_fetch(" select count(*) as cnt from {$g5['member_table']} ", false);
$member_count = is_array($member_count) ? (int)$member_count['cnt'] : 0;
?>

<style>
.sd_tiles{display:flex;flex-wrap:wrap;gap:10px;margin:0 0 20px}
.sd_tile{flex:1 1 160px;min-width:140px;background:#fff;border:1px solid #d5dce8;border-radius:4px;padding:14px 16px}
.sd_tile dt{font-size:0.85em;color:#666;margin:0 0 6px}
.sd_tile dd{margin:0;font-size:1.4em;font-weight:bold;color:#333}
.sd_tile dd small{font-size:0.6em;font-weight:normal;color:#888;margin-left:4px}
.sd_sec{margin:0 0 30px}
.sd_sec h2{font-size:1.15em;margin:0 0 10px;padding-left:10px;border-left:3px solid #3a8afd}
.sd_toolbar{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px;margin:0 0 8px}
.sd_toolbar p{margin:0;color:#666;font-size:0.9em}
.sd_tbl_wrap{overflow-x:auto;-webkit-overflow-scrolling:touch}
.sd_tbl_wrap table{min-width:640px}
.sd_tbl_wrap th a{color:#333;text-decoration:none}
.sd_tbl_wrap th a:hover,.sd_tbl_wrap th a:focus{text-decoration:underline}
.sd_num{text-align:right;white-space:nowrap}
.sd_bar{position:relative;display:block;height:8px;background:#eef1f6;border-radius:4px;margin-top:4px;min-width:80px}
.sd_bar i{position:absolute;left:0;top:0;bottom:0;background:#3a8afd;border-radius:4px}
.sd_bar.sd_bar_size i{background:#ff8a3d}
.sd_total td{font-weight:bold;background:#f6f8fb}
.sd_muted{color:#999}
.sd_crumb{margin:0 0 8px;font-size:0.95em}
.sd_crumb a{color:#3a8afd}
.sd_crumb span[aria-hidden]{margin:0 4px;color:#aaa}
.sd_missing{color:#d9534f}
@media (max-width:640px){
  .sd_tile{flex-basis:calc(50% - 5px)}
  .sd_tile dd{font-size:1.15em}
}
</style>

<div class="local_desc01 local_desc">
    <p>
        게시판별 게시글·댓글·첨부파일 수량과 <strong>data</strong> 폴더의 하위 폴더 용량을 한눈에 확인합니다.
        폴더 용량은 부하를 줄이기 위해 10분간 캐시되며, 최신 값이 필요하면 <strong>새로 계산</strong> 버튼을 누르세요.
    </p>
</div>

<section class="sd_sec" aria-labelledby="sd_summary_h">
    <h2 id="sd_summary_h">요약</h2>
    <dl class="sd_tiles">
        <div class="sd_tile">
            <dt>게시판 수</dt>
            <dd><?php echo number_format(count($boards)); ?><small>개</small></dd>
        </div>
        <div class="sd_tile">
            <dt>전체 게시글</dt>
            <dd><?php echo number_format($board_totals['posts']); ?><small>건</small></dd>
        </div>
        <div class="sd_tile">
            <dt>전체 댓글</dt>
            <dd><?php echo number_format($board_totals['comments']); ?><small>건</small></dd>
        </div>
        <div class="sd_tile">
            <dt>첨부파일</dt>
            <dd><?php echo number_format($board_totals['files']); ?><small>개 / <?php echo sd_format_bytes($board_totals['fsize']); ?></small></dd>
        </div>
        <div class="sd_tile">
            <dt>회원 수</dt>
            <dd><?php echo number_format($member_count); ?><small>명</small></dd>
        </div>
        <div class="sd_tile">
            <dt>data 폴더 총 용량</dt>
            <dd><?php echo sd_format_bytes($data_total); ?><small><?php echo number_format($root_scan['total']['files']); ?> 파일</small></dd>
        </div>
        <?php if ($disk_total) { ?>
        <div class="sd_tile">
            <dt>디스크 여유 공간</dt>
            <dd><?php echo sd_format_bytes($disk_free); ?><small>/ <?php echo sd_format_bytes($disk_total); ?></small></dd>
        </div>
        <?php } ?>
    </dl>
</section>

<section class="sd_sec" aria-labelledby="sd_board_h">
    <h2 id="sd_board_h">게시판별 게시글 수량</h2>
    <div class="sd_toolbar">
        <p>열 제목을 누르면 해당 항목으로 정렬됩니다. 현재 정렬: <strong><?php echo sd_h($sort); ?></strong> (<?php echo $order === 'desc' ? '내림차순' : '오름차순'; ?>)</p>
    </div>
    <div class="tbl_head01 tbl_wrap sd_tbl_wrap">
        <table>
            <caption>게시판별 게시글, 댓글, 첨부파일 수량 및 첨부 폴더 용량</caption>
            <thead>
                <tr>
                    <th scope="col">그룹</th>
                    <th scope="col"<?php echo sd_aria_sort('name', $sort, $order); ?>><?php echo sd_sort_link($self_url, 'name', '게시판', $sort, $order, $dir); ?></th>
                    <th scope="col" class="sd_num"<?php echo sd_aria_sort('posts', $sort, $order); ?>><?php echo sd_sort_link($self_url, 'posts', '게시글', $sort, $order, $dir); ?></th>
                    <th scope="col" class="sd_num"<?php echo sd_aria_sort('comments', $sort, $order); ?>><?php echo sd_sort_link($self_url, 'comments', '댓글', $sort, $order, $dir); ?></th>
                    <th scope="col" class="sd_num"<?php echo sd_aria_sort('total', $sort, $order); ?>><?php echo sd_sort_link($self_url, 'total', '합계', $sort, $order, $dir); ?></th>
                    <th scope="col" class="sd_num"<?php echo sd_aria_sort('files', $sort, $order); ?>><?php echo sd_sort_link($self_url, 'files', '첨부파일', $sort, $order, $dir); ?></th>
                    <th scope="col" class="sd_num"<?php echo sd_aria_sort('fsize', $sort, $order); ?>><?php echo sd_sort_link($self_url, 'fsize', '첨부 용량(DB)', $sort, $order, $dir); ?></th>
                    <th scope="col" class="sd_num"<?php echo sd_aria_sort('dsize', $sort, $order); ?>><?php echo sd_sort_link($self_url, 'dsize', '폴더 용량', $sort, $order, $dir); ?></th>
                    <th scope="col">관리</th>
                </tr>
            </thead>
            <tbody>
            <?php
            if (!$boards) {
                echo '<tr><td colspan="9" class="empty_table">등록된 게시판이 없습니다.</td></tr>';
            }
            foreach ($boards as $i => $b) {
                $pct = $max_posts > 0 ? round($b['posts'] / $max_posts * 100) : 0;
                $bg  = ($i % 2) ? 'bg1' : 'bg0';
            ?>
                <tr class="<?php echo $bg; ?>">
                    <td><?php echo sd_h($b['gr_subject']); ?></td>
                    <td>
                        <a href="<?php echo G5_BBS_URL; ?>/board.php?bo_table=<?php echo sd_h($b['bo_table']); ?>" target="_blank" rel="noopener">
                            <?php echo sd_h($b['bo_subject']); ?>
                        </a>
                        <span class="sd_muted">(<?php echo sd_h($b['bo_table']); ?>)</span>
                        <?php if (!$b['exists']) { ?><span class="sd_missing">테이블 없음</span><?php } ?>
                    </td>
                    <td class="sd_num">
                        <?php echo number_format($b['posts']); ?>
                        <span class="sd_bar" aria-hidden="true"><i style="width:<?php echo $pct; ?>%"></i></span>
                    </td>
                    <td class="sd_num"><?php echo number_format($b['comments']); ?></td>
                    <td class="sd_num"><?php echo number_format($b['total']); ?></td>
                    <td class="sd_num"><?php echo number_format($b['files']); ?></td>
                    <td class="sd_num"><?php echo sd_format_bytes($b['fsize']); ?></td>
                    <td class="sd_num">
                        <?php if ($b['dsize'] > 0) { ?>
                        <a href="<?php echo sd_h($self_url.'?dir=file/'.$b['bo_table']); ?>" title="폴더 상세 보기"><?php echo sd_format_bytes($b['dsize']); ?></a>
                        <?php } else { ?>
                        <span class="sd_muted">-</span>
                        <?php } ?>
                    </td>
                    <td class="td_mng td_mng_s">
                        <a href="<?php echo G5_ADMIN_URL; ?>/board_form.php?w=u&amp;bo_table=<?php echo sd_h($b['bo_table']); ?>" class="btn btn_03">
                            <span class="sound_only"><?php echo sd_h($b['bo_subject']); ?> </span>설정
                        </a>
                    </td>
                </tr>
            <?php } ?>
            </tbody>
            <?php if ($boards) { ?>
            <tfoot>
                <tr class="sd_total">
                    <th scope="row" colspan="2">합계</th>
                    <td class="sd_num"><?php echo number_format($board_totals['posts']); ?></td>
                    <td class="sd_num"><?php echo number_format($board_totals['comments']); ?></td>
                    <td class="sd_num"><?php echo number_format($board_totals['total']); ?></td>
                    <td class="sd_num"><?php echo number_format($board_totals['files']); ?></td>
                    <td class="sd_num"><?php echo sd_format_bytes($board_totals['fsize']); ?></td>
                    <td class="sd_num"><?php echo sd_format_bytes($board_totals['dsize']); ?></td>
                    <td></td>
                </tr>
            </tfoot>
            <?php } ?>
        </table>
    </div>
</section>

<section class="sd_sec" aria-labelledby="sd_data_h">
    <h2 id="sd_data_h">data 폴더 용량 (용량순)</h2>

    <nav class="sd_crumb" aria-label="data 폴더 경로">
        <?php if ($dir === '') { ?>
            <strong aria-current="page">data</strong>
        <?php } else { ?>
            <a href="<?php echo sd_h($self_url); ?>">data</a>
            <?php foreach ($crumbs as $ci => $c) { ?>
                <span aria-hidden="true">/</span>
                <?php if ($ci === count($crumbs) - 1) { ?>
                    <strong aria-current="page"><?php echo sd_h($c['name']); ?></strong>
                <?php } else { ?>
                    <a href="<?php echo sd_h($self_url.'?dir='.$c['dir']); ?>"><?php echo sd_h($c['name']); ?></a>
                <?php } ?>
            <?php } ?>
        <?php } ?>
    </nav>

    <div class="sd_toolbar">
        <p>
            현재 폴더 총 용량 <strong><?php echo sd_format_bytes($scan['total']['size']); ?></strong>
            (<?php echo number_format($scan['total']['files']); ?> 파일),
            마지막 계산: <?php echo date('Y-m-d H:i:s', $scan['scanned_at']); ?>
        </p>
        <a href="<?php echo sd_h($self_url.'?'.http_build_query(array_filter(array('dir' => $dir, 'refresh' => 1)))); ?>" class="btn btn_02">새로 계산</a>
    </div>

    <div class="tbl_head01 tbl_wrap sd_tbl_wrap">
        <table>
            <caption><?php echo $dir === '' ? 'data' : 'data/'.sd_h($dir); ?> 하위 폴더 용량 목록 (용량 내림차순)</caption>
            <thead>
                <tr>
                    <th scope="col">순위</th>
                    <th scope="col">폴더</th>
                    <th scope="col" class="sd_num" aria-sort="descending">용량</th>
                    <th scope="col" class="sd_num">비율</th>
                    <th scope="col" class="sd_num">파일 수</th>
                    <th scope="col">수정일</th>
                </tr>
            </thead>
            <tbody>
            <?php
            if (!$scan['dirs']) {
                echo '<tr><td colspan="6" class="empty_table">하위 폴더가 없습니다.</td></tr>';
            }
            foreach ($scan['dirs'] as $i => $d) {
                $pct   = $max_size > 0 ? round($d['size'] / $max_size * 100) : 0;
                $ratio = $scan['total']['size'] > 0 ? round($d['size'] / $scan['total']['size'] * 100, 1) : 0;
                $bg    = ($i % 2) ? 'bg1' : 'bg0';
                $sub   = ($dir === '' ? '' : $dir.'/').$d['name'];
            ?>
                <tr class="<?php echo $bg; ?>">
                    <td class="sd_num"><?php echo $i + 1; ?></td>
                    <td>
                        <a href="<?php echo sd_h($self_url.'?dir='.$sub); ?>"><?php echo sd_h($d['name']); ?></a>
                        <?php if (!empty($d['link'])) { ?><span class="sd_muted">(링크)</span><?php } ?>
                    </td>
                    <td class="sd_num">
                        <?php echo sd_format_bytes($d['size']); ?>
                        <span class="sd_bar sd_bar_size" aria-hidden="true"><i style="width:<?php echo $pct; ?>%"></i></span>
                    </td>
                    <td class="sd_num"><?php echo $ratio; ?>%</td>
                    <td class="sd_num"><?php echo number_format($d['files']); ?></td>
                    <td><?php echo $d['modified'] ? date('Y-m-d H:i', $d['modified']) : '-'; ?></td>
                </tr>
            <?php } ?>
            <?php if ($scan['loose']['files'] > 0) { ?>
                <tr class="bg0">
                    <td class="sd_num">-</td>
                    <td><span class="sd_muted">(폴더에 직접 포함된 파일)</span></td>
                    <td class="sd_num"><?php echo sd_format_bytes($scan['loose']['size']); ?></td>
                    <td class="sd_num"><?php echo $scan['total']['size'] > 0 ? round($scan['loose']['size'] / $scan['total']['size'] * 100, 1) : 0; ?>%</td>
                    <td class="sd_num"><?php echo number_format($scan['loose']['files']); ?></td>
                    <td>-</td>
                </tr>
            <?php } ?>
            </tbody>
            <tfoot>
                <tr class="sd_total">
                    <th scope="row" colspan="2">합계</th>
                    <td class="sd_num"><?php echo sd_format_bytes($scan['total']['size']); ?></td>
                    <td class="sd_num">100%</td>
                    <td class="sd_num"><?php echo number_format($scan['total']['files']); ?></td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
</section>

<?php
include_once('./admin.tail.php');
