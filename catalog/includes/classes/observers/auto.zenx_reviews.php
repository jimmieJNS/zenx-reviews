<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX Reviews storefront injection (no core/template edits):
 * - Product page: replaces the Reviews tab panel with the zenX panel
 *   (summary, distribution bars, sort/filter, photos, verified badges,
 *   helpful/report, owner replies) and hides empty stars when set.
 * - Listing pages: batch-fetches ratings and adds stars to cards.
 * - Homepage / placeholder: latest-reviews widget.
 * Schema is NOT emitted here; zenX Structured Data remains the single
 * schema source and reads the same stock reviews tables.
 */
class zcObserverZenxReviews extends base
{
    public function __construct() { $this->attach($this, ['NOTIFY_FOOTER_END']); }

    public function update(&$class, $eventID, $paramsArray = [])
    {
        global $current_page_base;
        if (!class_exists('ZenxReviewsManager')) {
            require_once __DIR__ . '/../ZenxReviewsManager.php';
        }
        if (!ZenxReviewsManager::enabled()) return;
        $page = (string)($current_page_base ?? '');
        $productsId = isset($_GET['products_id']) ? (int)$_GET['products_id'] : 0;
        $isProduct = $productsId > 0 && strpos($page, 'product_info') !== false;
        $endpoint = html_entity_decode(zen_href_link('zenx_reviews'), ENT_QUOTES, 'UTF-8');
        // Encapsulated plugin files are not web-served, so the stylesheet
        // is inlined from the plugin folder (the template-path URL returned
        // the homepage HTML and the panel rendered unstyled).
        $cssFile = __DIR__ . '/../../templates/default/css/zenx_reviews.css';
        $css = is_readable($cssFile) ? (string)file_get_contents($cssFile) : '';
        $panel = '';
        $summary = null;
        if ($isProduct) {
            $sort = isset($_GET['zr_sort']) ? (string)$_GET['zr_sort'] : 'newest';
            $filter = isset($_GET['zr_filter']) ? (string)$_GET['zr_filter'] : '';
            $panel = ZenxReviewsManager::panelHtml($productsId, $sort, $filter);
            $summary = ZenxReviewsManager::summary($productsId);
        }
        $config = [
            'endpoint' => $endpoint,
            'csrf' => ZenxReviewsManager::csrfToken(),
            'isProduct' => $isProduct,
            'productsId' => $productsId,
            'panel' => $panel,
            'count' => $summary['count'] ?? null,
            'hideEmpty' => ZenxReviewsManager::flag('ZENX_REVIEWS_HIDE_EMPTY', true),
            'listingStars' => ZenxReviewsManager::flag('ZENX_REVIEWS_LISTING_STARS', true),
            'widget' => ZenxReviewsManager::flag('ZENX_REVIEWS_WIDGET', true),
            'isHome' => in_array($page, ['index'], true) && empty($_GET['cPath']),
        ];
        ?>
<?php if ($css !== '') { ?><style>/* zenX Reviews v1.0.1 */<?= $css ?></style><?php } ?>
<script>
(function(){
  var cfg = <?= json_encode($config) ?>;
  function stars(avg){
    var full = Math.max(0, Math.min(5, Math.round(avg))), s = '';
    for (var i = 0; i < full; i++) s += '★';
    for (var j = full; j < 5; j++) s += '☆';
    return s;
  }
  function wireActions(root){
    root.querySelectorAll('.zenx-rev-helpful').forEach(function(btn){
      if (btn.dataset.wired) return; btn.dataset.wired = '1';
      btn.addEventListener('click', function(){
        var body = new URLSearchParams({reviews_id: btn.dataset.review, zr_csrf: cfg.csrf});
        fetch(cfg.endpoint + (cfg.endpoint.indexOf('?') > -1 ? '&' : '?') + 'zr_action=helpful',
          {method: 'POST', body: body, credentials: 'same-origin'})
          .then(function(r){ return r.json(); })
          .then(function(d){ if (d.ok) btn.textContent = 'Helpful (' + d.count + ')' + (d.already ? ' ✓' : ''); })
          .catch(function(){});
      });
    });
    root.querySelectorAll('.zenx-rev-report').forEach(function(btn){
      if (btn.dataset.wired) return; btn.dataset.wired = '1';
      btn.addEventListener('click', function(){
        var reason = window.prompt('Why are you reporting this review? (optional)');
        if (reason === null) return;
        var body = new URLSearchParams({reviews_id: btn.dataset.review, reason: reason, zr_csrf: cfg.csrf});
        fetch(cfg.endpoint + (cfg.endpoint.indexOf('?') > -1 ? '&' : '?') + 'zr_action=report',
          {method: 'POST', body: body, credentials: 'same-origin'})
          .then(function(){ btn.textContent = 'Reported ✓'; btn.disabled = true; })
          .catch(function(){});
      });
    });
  }
  function run(){
    var pane = document.querySelector('[id^="zenxTab-"][id$="-reviews"]')
      || document.getElementById('zenxReviewsPlaceholder');
    function applyPanel(html, count){
      if (pane && html) { pane.innerHTML = html; wireActions(pane); }
      if (cfg.hideEmpty && count === 0) {
        document.querySelectorAll('.zenx-review-summary').forEach(function(el){ el.style.display = 'none'; });
      }
    }
    if (cfg.isProduct && cfg.panel) {
      applyPanel(cfg.panel, cfg.count);
    } else if (pane) {
      // Pretty-URL product pages may not carry products_id in the query;
      // the tab id does (zenxTab-<pid>-reviews).
      var m = pane.id.match(/zenxTab-(\d+)-reviews/);
      var pid = m ? m[1] : (pane.dataset.productsId || '');
      if (pid) {
        var qs = new URLSearchParams(window.location.search);
        fetch(cfg.endpoint + (cfg.endpoint.indexOf('?') > -1 ? '&' : '?')
            + 'zr_action=panel&products_id=' + pid
            + '&zr_sort=' + encodeURIComponent(qs.get('zr_sort') || 'newest')
            + '&zr_filter=' + encodeURIComponent(qs.get('zr_filter') || ''),
            {credentials: 'same-origin'})
          .then(function(r){ return r.text(); })
          .then(function(html){
            var count = null;
            var cm = html.match(/data-count="(\d+)"/);
            if (cm) count = parseInt(cm[1], 10);
            applyPanel(html, count);
          }).catch(function(){});
      }
    }
    wireActions(document);
    // Listing-card stars: collect product ids from card links/forms.
    if (cfg.listingStars && !cfg.isProduct) {
      var cards = {};
      document.querySelectorAll('a[href*="products_id="], input[name="products_id"]').forEach(function(el){
        var id = null;
        if (el.tagName === 'INPUT') id = el.value;
        else { var m = el.href.match(/products_id=(\d+)/); if (m) id = m[1]; }
        if (!id || cards[id]) return;
        var card = el.closest('.card, .productListing-data, .item, li, .col');
        if (card) cards[id] = card;
      });
      var ids = Object.keys(cards);
      if (ids.length) {
        fetch(cfg.endpoint + (cfg.endpoint.indexOf('?') > -1 ? '&' : '?')
            + 'zr_action=ratings&ids=' + ids.join(','), {credentials: 'same-origin'})
          .then(function(r){ return r.json(); })
          .then(function(data){
            Object.keys(data).forEach(function(id){
              var card = cards[id]; if (!card || card.querySelector('.zenx-rev-listing-stars')) return;
              var span = document.createElement('span');
              span.className = 'zenx-rev-listing-stars zenx-rev-stars';
              span.textContent = stars(data[id].avg) + ' ' + data[id].avg.toFixed(1)
                + ' (' + data[id].count + ')';
              var title = card.querySelector('.card-title, h2, h3, .itemTitle') || card;
              title.appendChild(span);
            });
          }).catch(function(){});
      }
    }
    // Latest-reviews widget: placeholder anywhere, else homepage above footer.
    if (cfg.widget) {
      var host = document.getElementById('zenxReviewsWidget');
      if (host || cfg.isHome) {
        fetch(cfg.endpoint + (cfg.endpoint.indexOf('?') > -1 ? '&' : '?') + 'zr_action=widget',
            {credentials: 'same-origin'})
          .then(function(r){ return r.text(); })
          .then(function(html){
            if (!html.trim()) return;
            var wrap = document.createElement('div');
            wrap.innerHTML = html;
            if (host) host.appendChild(wrap);
            else {
              var footer = document.querySelector('footer');
              var main = document.querySelector('main, .centerColumn') || document.body;
              if (footer && footer.parentNode) footer.parentNode.insertBefore(wrap, footer);
              else main.appendChild(wrap);
            }
            wireActions(wrap);
          }).catch(function(){});
      }
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run);
  else run();
})();
</script>
        <?php
    }
}
