<?php
/** Run with WP-CLI eval-file. All paid HTTP requests are intercepted in-process. */
if (!defined('WP_CLI') || !WP_CLI) { exit; }

use CaseThemes\AI\Content;
use CaseThemes\AI\Settings;
use CaseThemes\AI\Providers;

$GLOBALS['ctai_test_passed'] = 0;
function ctai_assert($condition, string $message): void {
    
    if (!$condition) { throw new RuntimeException('FAIL: ' . $message); }
    ++$GLOBALS['ctai_test_passed']; WP_CLI::log('PASS: ' . $message);
}
function ctai_request(string $route, array $data = [], string $method = 'POST', bool $nonce = true) {
    $r = new WP_REST_Request($method, '/casethemes-ai/v1/' . $route);
    if ($nonce) $r->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
    $r->set_header('Content-Type', 'application/json');
    if ($method === 'GET') $r->set_query_params($data); else $r->set_body(wp_json_encode($data));
    return rest_do_request($r);
}
function ctai_ok(string $route, array $data = [], string $method = 'POST'): array {
    $r = ctai_request($route, $data, $method);
    if ($r->get_status() >= 300) throw new RuntimeException($route . ': ' . wp_json_encode($r->get_data()));
    return $r->get_data();
}
$admin = get_users(['role' => 'administrator', 'number' => 1])[0]->ID;
wp_set_current_user($admin);
$backup = [];
foreach (['ctai_settings', 'ctai_rate', 'ctai_usage'] as $opt) $backup[$opt] = get_option($opt, null);
$created = []; $jobs = []; $attachments = []; $mode = 'valid'; $requests = 0;
$source_id = (int) get_option('page_on_front');
if (!$source_id || !get_post_meta($source_id, '_elementor_data', true)) {
    $source_id = (int) get_posts(['post_type'=>'page', 'meta_key'=>'_elementor_data', 'numberposts'=>1])[0]->ID;
}
$source = get_post_meta($source_id, '_elementor_data', true);
$source_hash = hash('sha256', serialize(get_post_meta($source_id)));
$mock = static function ($pre, $args, $url) use (&$mode, &$requests) {
    if (!preg_match('#^https://(api\.openai\.com|api\.anthropic\.com|api\.deepseek\.com|api\.x\.ai|generativelanguage\.googleapis\.com)/#', $url)) {
        return new WP_Error('test_no_network', 'External HTTP is disabled during tests.');
    }
    ++$requests;
    if ($mode === 'rate') return ['response'=>['code'=>429], 'headers'=>[], 'body'=>'{"error":{"message":"secret-must-not-leak"}}'];
    if ($mode === 'timeout') return new WP_Error('http_request_failed', 'secret-must-not-leak');
    if ($mode === 'badimage') return ['response'=>['code'=>200], 'headers'=>[], 'body'=>wp_json_encode(['data'=>[['b64_json'=>base64_encode('<svg onload="alert(1)"></svg>')]]])];
    $body = json_decode($args['body'] ?? '{}', true);
    if (str_ends_with($url, '/models')) $result=['data'=>[['id'=>'test-model']]];
    elseif (str_contains($url, 'images/generations') || isset($body['generationConfig']['responseModalities'])) {
        $image = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aOZkAAAAASUVORK5CYII=';
        $result = str_contains($url, 'googleapis') ? ['candidates'=>[['content'=>['parts'=>[['inlineData'=>['data'=>$image]]]]]]] : ['data'=>[['b64_json'=>$image]]];
    } else {
        $prompt = $body['input'] ?? $body['messages'][count($body['messages'] ?? [])-1]['content'] ?? $body['contents'][0]['parts'][0]['text'] ?? '';
        $payload = json_decode($prompt, true); $out = [];
        foreach ($payload['fields'] ?? [] as $f) $out[$f['id']] = mb_substr('Dental care', 0, $f['max_length']);
        $text = $out ? wp_json_encode($out) : 'A useful test response.';
        if ($mode === 'malformed') $text = '{"unexpected":"bad field"}';
        if (str_contains($url, 'googleapis')) $result=['candidates'=>[['content'=>['parts'=>[['text'=>$text]]]]]];
        elseif (str_contains($url, 'anthropic')) $result=['content'=>[['type'=>'text','text'=>$text]]];
        elseif (str_contains($url, '/responses')) $result=['output'=>[['content'=>[['type'=>'output_text','text'=>$text]]]]];
        else $result=['choices'=>[['message'=>['content'=>$text]]]];
        $result['usage']=['total_tokens'=>12];
    }
    return ['response'=>['code'=>200], 'headers'=>[], 'body'=>wp_json_encode($result)];
};
add_filter('pre_http_request', $mock, PHP_INT_MAX, 3);
try {
    $providers=[]; foreach (Settings::catalog() as $id=>$info) $providers[$id]=['key'=>'ctai-test-key-not-real'];
    Settings::save(['providers'=>$providers,'hourly_limit'=>200,'profile'=>['name'=>'Example Dental (TEST)','industry'=>'Dentistry']]);
    ctai_assert(Settings::key('openai') === 'ctai-test-key-not-real', 'Encrypted key round-trip');
    ctai_assert(!str_contains(wp_json_encode(Settings::public_data()), 'ctai-test-key'), 'No key in public settings');
    ctai_assert(!str_contains(wp_json_encode(get_option('ctai_settings')), 'ctai-test-key'), 'No plaintext key at rest');
    $unauthorized=ctai_request('bootstrap',[],'GET',false);
    ctai_assert($unauthorized->get_status() >= 400, 'Missing REST nonce rejected');
    wp_set_current_user(0);
    ctai_assert(ctai_request('bootstrap',[],'GET')->get_status() >= 400, 'Unauthenticated access rejected');
    wp_set_current_user($admin);
    register_post_type('ctai_test_service', ['public'=>true, 'show_ui'=>true, 'supports'=>['title','editor']]);
    register_post_type('ctai_test_hidden', ['public'=>false, 'show_ui'=>true, 'supports'=>['title','editor']]);
    register_post_type('ctai_test_locked', ['public'=>true, 'show_ui'=>true, 'supports'=>['title','editor'], 'capabilities'=>['create_posts'=>'do_not_allow']]);
    $catalog = ctai_ok('bootstrap', [], 'GET')['post_types'];
    ctai_assert(in_array('ctai_test_service', array_column($catalog, 'name'), true), 'Public custom post type available in Content Studio');
    foreach (['post', 'page', 'ctai_test_service'] as $type) {
        $draft = ctai_ok('draft', ['post_type'=>$type, 'title'=>'AI content test', 'text'=>'Service description']);
        $created[] = $draft['id'];
        ctai_assert(get_post_type($draft['id']) === $type && get_post_status($draft['id']) === 'draft', 'Draft saved in requested type: '.$type);
        if ($type === 'ctai_test_service') {
            update_post_meta($draft['id'], '_elementor_data', wp_slash($source));
            $custom = ctai_ok('scan', ['page_id'=>$draft['id']]); $jobs[] = $custom['id'];
            ctai_assert(count($custom['fields']) > 0, 'Custom post type Elementor content can be scanned');
        }
    }
    foreach (['ctai_change', 'attachment', 'pxl-template', 'e-floating-buttons', 'ctai_test_hidden', 'ctai_test_locked', 'missing_type'] as $type) {
        ctai_assert(ctai_request('draft', ['post_type'=>$type, 'title'=>'Blocked', 'text'=>'Blocked'])->get_status() >= 400, 'Unsafe or unauthorized draft type rejected: '.$type);
    }
    $record = wp_insert_post(['post_type'=>'ctai_test_service','post_status'=>'draft','post_title'=>'Original service','post_excerpt'=>'Verified service summary',
        'post_content'=>'<!-- wp:paragraph --><p>Original <strong>service</strong> description.</p><!-- /wp:paragraph -->']);
    $created[] = $record;
    update_post_meta($record, 'price', '150');
    $recordBefore = \CaseThemes\AI\Records::read($record);
    $recordPost = get_post($record);
    $rj = ctai_ok('scan', ['page_id'=>$record, 'kind'=>'record']); $jobs[]=$rj['id'];
    ctai_assert($rj['kind']==='record' && count($rj['fields'])===5, 'Post review includes title, excerpt and visible body fragments');
    $rj = ctai_ok('generate', ['id'=>$rj['id']]);
    $changes = $rj['proposed'];
    $preview = ctai_ok('preview', ['id'=>$rj['id'], 'changes'=>$changes]);
    ctai_assert(str_contains($preview['after'], 'ctai_view=after') && str_contains($preview['before'], 'ctai_view=before'), 'Private original/proposed preview links generated');
    ctai_assert(\CaseThemes\AI\Records::read($record)===$recordBefore, 'Preview leaves source post unchanged');
    ctai_assert(!isset(ctai_ok('job',['id'=>$rj['id']],'GET')['preview_raw']), 'Preview payload hidden from public review response');
    ctai_assert(ctai_request('preview',['id'=>$rj['id'],'changes'=>['forged'=>'bad']])->get_status()===400, 'Preview rejects unknown fields');
    ctai_ok('apply', ['id'=>$rj['id'], 'changes'=>$changes]);
    $recordAfter = get_post($record);
    ctai_assert($recordAfter->post_status==='draft' && $recordAfter->post_name===$recordPost->post_name && get_post_meta($record,'price',true)==='150', 'Post apply preserves status, slug and custom fields');
    ctai_assert(str_contains($recordAfter->post_content, '<!-- wp:paragraph --><p>') && str_contains($recordAfter->post_content, '<strong>'), 'Post apply preserves block comments and HTML structure');
    ctai_assert(ctai_request('preview',['id'=>$rj['id'],'changes'=>$changes])->get_status()>=400, 'Applied reviews cannot produce stale previews');
    ctai_ok('restore', ['id'=>$rj['id']]);
    ctai_assert(\CaseThemes\AI\Records::read($record)===$recordBefore, 'Post restore recovers exact original fields');
    $rj=ctai_ok('scan',['page_id'=>$record,'kind'=>'record']);$jobs[]=$rj['id'];
    $rj=ctai_ok('generate',['id'=>$rj['id']]);
    wp_update_post(['ID'=>$record,'post_excerpt'=>'A later manual edit']);
    ctai_assert(ctai_request('apply',['id'=>$rj['id'],'changes'=>$rj['proposed']])->get_status()===409, 'Post apply blocks concurrent manual changes');
    ctai_assert(ctai_request('preview',['id'=>$rj['id'],'changes'=>$rj['proposed']])->get_status()===409, 'Preview blocks stale source');
    wp_update_post(['ID'=>$record,'post_content'=>'<!-- wp:block {"ref":123} /-->']);
    $rj=ctai_ok('scan',['page_id'=>$record,'kind'=>'record']);$jobs[]=$rj['id'];
    ctai_assert(!in_array('Body',array_column($rj['fields'],'label'),true), 'Synced/dynamic blocks excluded from post body review');
    update_post_meta($record,'_elementor_data',wp_slash($source));
    $rj=ctai_ok('scan',['page_id'=>$record,'kind'=>'record']);$jobs[]=$rj['id'];
    ctai_assert(!in_array('Body',array_column($rj['fields'],'label'),true), 'Elementor post body cannot be overwritten by native field review');
    delete_post_meta($record,'_elementor_data');
    wp_update_post(['ID'=>$record,'post_excerpt'=>'']);
    $empty=ctai_ok('scan',['page_id'=>$record,'kind'=>'record']);$jobs[]=$empty['id'];
    ctai_assert(in_array('Excerpt',array_column($empty['fields'],'label'),true), 'Empty excerpt can be generated');
    $listing=ctai_ok('entries',['type'=>'ctai_test_service','search'=>'Original service'],'GET');
    ctai_assert(in_array($record,array_column($listing['items'],'id'),true), 'Existing content search finds custom post type');
    ctai_assert(ctai_request('entries',['type'=>'ctai_change'],'GET')->get_status()===400, 'Existing content search rejects private internal records');
    foreach (array_keys(Settings::catalog()) as $provider) {
        ctai_assert(Providers::test($provider)['models'] === ['test-model'], $provider . ' connection adapter');
        ctai_assert(Providers::text($provider,'Test','Test') === 'A useful test response.', $provider . ' text request and parser');
    }
    $fixture = '[{"id":"container1","elType":"container","settings":{"background_color":"#0462f1","empty":{}},"elements":[{"id":"h1","elType":"widget","widgetType":"pxl_heading","settings":{"title":"Hello <strong class=\"kept\">world</strong> [highlight text=\"KEEP\"]","title_color":"#123456","_animation":"fadeIn"},"elements":[]},{"id":"dyn","elType":"widget","widgetType":"heading","settings":{"title":"Do not change","__dynamic__":{"title":"dynamic tag"}},"elements":[]},{"id":"unknown","widgetType":"unknown-widget","settings":{"title":"Untouched"},"elements":[]}]}]';
    $scan=Content::scan($fixture);
    ctai_assert(count($scan['fields']) === 2, 'Scanner protects dynamic fields, unknown widgets and shortcode attributes');
    $patched=Content::patch($fixture,$scan['fields'],[$scan['fields'][0]['id']=>'New <script> [danger]']);
    ctai_assert(str_contains($patched,'<strong class=') && str_contains($patched,'[highlight text=') && str_contains($patched,'"empty":{}') && str_contains($patched,'fadeIn'), 'Markup, shortcodes, empty objects and animation preserved');
    ctai_assert(str_contains($patched,'&lt;script&gt;') && str_contains($patched,'&#91;danger&#93;'), 'Generated markup and shortcode injection escaped');
    ctai_assert(count(Content::scan($fixture,'h1')['fields'])===2 && !Content::scan($fixture,'missing')['fields'], 'Element scope stays within selected widget');
    $bad=false; try { Content::patch($fixture,$scan['fields'],['unknown'=>'Injected']); } catch (InvalidArgumentException $e) {$bad=true;}
    ctai_assert($bad, 'Unknown field patches rejected');
    $bad=false; try { Content::patch($fixture,$scan['fields'],[$scan['fields'][0]['id']=>str_repeat('x',10000)]); } catch (InvalidArgumentException $e) {$bad=true;}
    ctai_assert($bad, 'Oversized text rejected');
    $quoted='[{"id":"q","widgetType":"text-editor","settings":{"editor":"<a title=\"x > y\">Hello</a> [code text=\"a ] b\"]"},"elements":[]}]';
    $qscan=Content::scan($quoted);
    ctai_assert(count($qscan['fields'])===1,'Quoted tag and shortcode delimiters are not interpreted as text');
    $qpatch=Content::patch($quoted,$qscan['fields'],[$qscan['fields'][0]['id']=>'Dental']);
    ctai_assert(str_contains($qpatch,'x > y') && str_contains($qpatch,'a ] b'),'Quoted attributes remain intact');

    $clone=wp_insert_post(['post_type'=>'page','post_status'=>'draft','post_title'=>'CaseThemes AI — Proactive workflow test','post_author'=>$admin]);
    $created[]=$clone;
    foreach (['_elementor_data','_elementor_edit_mode','_elementor_page_settings','_wp_page_template'] as $key) {
        update_post_meta($clone,$key,wp_slash(get_post_meta($source_id,$key,true)));
    }
    $job=ctai_ok('scan',['page_id'=>$clone]); $jobs[]=$job['id'];
    ctai_assert(count($job['fields'])>0, 'Active theme demo scan finds editable content');
    if (get_stylesheet() === 'monospace') {
        $covered = array_values(array_unique(array_column($job['fields'], 'widget')));
        ctai_assert(count($job['fields']) >= 100, 'Monospace Home 1 exposes broad editable text coverage');
        foreach (['pxl_heading', 'pxl_marquee', 'pxl_box', 'pxl_list', 'pxl_testimonial_carousel'] as $widget_type) {
            ctai_assert(in_array($widget_type, $covered, true), 'Monospace content control discovered: ' . $widget_type);
        }
        $technical = array_filter(array_column($job['fields'], 'label'), static function ($label) {
            return str_starts_with($label, '_') || str_contains($label, 'animate_delay') || $label === 'parallax_value';
        });
        ctai_assert(!$technical, 'Monospace technical Elementor controls excluded');
    }
    ctai_assert(!isset($job['original']) && !isset($job['fields'][0]['path']), 'Review response hides internal snapshot paths');
    $mode='malformed';
    ctai_assert(ctai_request('generate',['id'=>$job['id']])->get_status()===409, 'Malformed AI output rejected');
    ctai_assert(get_post_meta($clone,'_elementor_data',true)===$source, 'Generation failure leaves page untouched');
    $mode='valid';
    $job=ctai_ok('generate',['id'=>$job['id'],'provider'=>'openai']);
    ctai_assert(count($job['proposed'])===min(6,count($job['fields'])), 'Generation is bounded to six fields per request');
    ctai_assert(get_post_meta($clone,'_elementor_data',true)===$source, 'Generation stores proposals without altering page');
    $first=array_key_first($job['proposed']);
    ctai_assert(ctai_request('apply',['id'=>$job['id'],'changes'=>['rogue'=>'x']])->get_status()===400, 'Forged apply field rejected');
    $applied=ctai_ok('apply',['id'=>$job['id'],'changes'=>[$first=>'Dental care']]);
    $after=get_post_meta($clone,'_elementor_data',true);
    ctai_assert($applied['state']==='applied' && $after!==$source, 'Reviewed change applied to the draft copy');
    $expected=Content::patch($source,Content::scan($source)['fields'],[$first=>'Dental care']);
    ctai_assert($after===$expected, 'Full page equals exact text-only patch; no style or layout changes');
    ctai_assert(ctai_request('apply',['id'=>$job['id'],'changes'=>[$first=>'Again']])->get_status()===409, 'Duplicate apply rejected');
    ctai_ok('restore',['id'=>$job['id']]);
    ctai_assert(get_post_meta($clone,'_elementor_data',true)===$source, 'Restore recovers original Elementor JSON byte-for-byte');
    $stale=ctai_ok('scan',['page_id'=>$clone]); $jobs[]=$stale['id'];
    update_post_meta($clone,'_elementor_data',wp_slash($source.' '));
    ctai_assert(ctai_request('generate',['id'=>$stale['id']])->get_status()===409, 'Concurrent page edit blocks stale generation');
    update_post_meta($clone,'_elementor_data',wp_slash($source));
    $conflict=ctai_ok('scan',['page_id'=>$clone]);$jobs[]=$conflict['id'];
    $conflict=ctai_ok('generate',['id'=>$conflict['id']]);
    ctai_ok('apply',['id'=>$conflict['id'],'changes'=>[array_key_first($conflict['proposed'])=>'Dental care']]);
    $saved=get_post_meta($clone,'_elementor_data',true);
    update_post_meta($clone,'_elementor_data',wp_slash($saved.' '));
    ctai_assert(ctai_request('restore',['id'=>$conflict['id']])->get_status()===409, 'Restore protects later page edits');
    update_post_meta($clone,'_elementor_data',wp_slash($saved));ctai_ok('restore',['id'=>$conflict['id']]);
    $mode='rate';$beforeRequests=$requests;
    $error=ctai_request('studio',['prompt'=>'Test','provider'=>'openai']);
    ctai_assert($error->get_status()===409 && !str_contains(wp_json_encode($error->get_data()),'secret-must-not-leak'), 'Provider error sanitization');
    ctai_assert($requests===$beforeRequests+1, 'Provider errors are not automatically retried');
    $mode='timeout';ctai_assert(ctai_request('studio',['prompt'=>'Test'])->get_status()===409,'Provider timeout handled');
    $mode='badimage';$bad=false;try{Providers::image('openai','test','1:1');}catch(RuntimeException $e){$bad=true;}
    ctai_assert($bad,'Non-raster provider image rejected');
    $mode='valid';
    foreach (['openai','google','xai'] as $provider) {
        $image=Providers::image($provider,'Integration test image','1:1');$attachments[]=$image['id'];
        ctai_assert(wp_attachment_is_image($image['id']),$provider.' image response saved as valid Media Library attachment');
    }
    if ($job['images']) {
        $ij=ctai_ok('scan',['page_id'=>$clone]);$jobs[]=$ij['id'];
        ctai_ok('replace-image',['id'=>$ij['id'],'field_id'=>$ij['images'][0]['id'],'attachment_id'=>$attachments[0]]);
        ctai_ok('restore',['id'=>$ij['id']]);
        ctai_assert(get_post_meta($clone,'_elementor_data',true)===$source,'Image replacement and restore preserve original document');
    }
    update_option('ctai_rate',['start'=>time(),'count'=>200],false);
    ctai_assert(ctai_request('studio',['prompt'=>'Test'])->get_status()===409,'Website hourly limit enforced');
    ctai_assert(hash('sha256',serialize(get_post_meta($source_id)))===$source_hash,'Original imported demo page and metadata unchanged');
    if (getenv('CTAI_KEEP_UI_FIXTURE') === '1') {
        update_option('ctai_rate',['start'=>time(),'count'=>0],false);
        $ui=ctai_ok('scan',['page_id'=>$clone]);
        $ui=ctai_ok('generate',['id'=>$ui['id']]);
        $created=array_values(array_diff($created,[$clone]));
        $native = wp_insert_post(['post_type'=>'post','post_status'=>'draft','post_author'=>$admin,'post_title'=>'CaseThemes AI native preview test','post_content'=>'<p>Original clinic description.</p>']);
        $nj=ctai_ok('scan',['page_id'=>$native,'kind'=>'record']);
        $nj=ctai_ok('generate',['id'=>$nj['id']]);
        WP_CLI::log('NATIVE_FIXTURE_PAGE='.$native.'; NATIVE_FIXTURE_JOB='.$nj['id']);
        WP_CLI::log('UI_FIXTURE_PAGE='.$clone.'; UI_FIXTURE_JOB='.$ui['id'].'; OUTPUT_IS_MOCKED=1');
    }
    WP_CLI::success($GLOBALS['ctai_test_passed'].' assertions passed. All AI responses were mocked; no paid API calls.');
    WP_CLI::log('SOURCE_PAGE='.$source_id.'; SOURCE_TITLE='.get_the_title($source_id));
} finally {
    remove_filter('pre_http_request',$mock,PHP_INT_MAX);
    foreach ($backup as $key=>$value) { if ($value===null) delete_option($key); else update_option($key,$value,false); }
    foreach ($jobs as $id) wp_delete_post($id,true);
    foreach ($attachments as $id) wp_delete_attachment($id,true);
    foreach ($created as $id) wp_delete_post($id,true);
}
