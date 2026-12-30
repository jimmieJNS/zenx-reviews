<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/** zenX Reviews storefront template: write form / latest reviews. */
$zr_e = static fn($v) => ZenxReviewsManager::e($v);
$zr_logged_in = !empty($_SESSION['customer_id']);
$zr_guest_ok = ZenxReviewsManager::flag('ZENX_REVIEWS_GUEST', true) || $zr_token_data;
$zr_google = ZenxReviewsManager::googleLink();
?>
<div class="centerColumn zenx-reviews-page">
<?php if (!ZenxReviewsManager::enabled()) { ?>
  <h1>Reviews</h1><p>Reviews are turned off right now.</p>
<?php } elseif ($zr_done) { ?>
  <h1>Reviews</h1>
  <?php if ($zr_message !== '') { ?><div class="alert alert-success"><?= $zr_e($zr_message) ?></div><?php } ?>
  <?php if ($zr_error !== '') { ?><div class="alert alert-danger"><?= $zr_e($zr_error) ?></div><?php } ?>
  <?php if ($zr_products_id > 0) { ?>
    <p><a class="btn btn-primary rounded-pill" href="<?= $zr_e(zen_href_link(zen_get_info_page($zr_products_id), 'products_id=' . $zr_products_id)) ?>">Back to the product</a></p>
  <?php } ?>
  <?php if ($zr_google !== '') { ?>
    <p>Prefer Google? <a href="<?= $zr_e($zr_google) ?>" target="_blank" rel="noopener">Review us on Google</a> instead — either way helps.</p>
  <?php } ?>
<?php } elseif ($zr_action === 'write') { ?>
  <h1>Write a Review<?= $zr_product_name !== '' ? ': ' . $zr_e($zr_product_name) : '' ?></h1>
  <?php if ($zr_error !== '') { ?><div class="alert alert-danger"><?= $zr_e($zr_error) ?></div><?php } ?>
  <?php if (!$zr_logged_in && !$zr_guest_ok) { ?>
    <p>Please <a href="<?= $zr_e(zen_href_link('login')) ?>">log in</a> to write a review.</p>
  <?php } elseif ($zr_products_id <= 0) { ?>
    <p>Please open a product and use its Write a Review button.</p>
  <?php } else { ?>
  <form method="post" enctype="multipart/form-data" class="zenx-rev-form"
        action="<?= $zr_e(zen_href_link('zenx_reviews', 'zr_action=write&products_id=' . $zr_products_id . ($zr_token !== '' ? '&token=' . urlencode($zr_token) : ''))) ?>">
    <input type="hidden" name="zr_csrf" value="<?= $zr_e(ZenxReviewsManager::csrfToken()) ?>">
    <div style="position:absolute;left:-9999px" aria-hidden="true">
      <label>Website <input type="text" name="zr_website" tabindex="-1" autocomplete="off"></label>
    </div>
    <fieldset class="zenx-rev-rating">
      <legend>Your rating</legend>
      <?php for ($i = 5; $i >= 1; $i--) { ?>
        <input type="radio" id="zr-star-<?= $i ?>" name="rating" value="<?= $i ?>" required
               <?= (isset($_POST['rating']) && (int)$_POST['rating'] === $i) ? 'checked' : '' ?>>
        <label for="zr-star-<?= $i ?>" title="<?= $i ?> star<?= $i === 1 ? '' : 's' ?>">★</label>
      <?php } ?>
    </fieldset>
    <div class="mb-3">
      <label class="form-label" for="zr-title">Headline</label>
      <input class="form-control" id="zr-title" name="title" maxlength="120"
             value="<?= $zr_e($_POST['title'] ?? '') ?>" placeholder="Sum it up in a line">
    </div>
    <div class="mb-3">
      <label class="form-label" for="zr-text">Your review</label>
      <textarea class="form-control" id="zr-text" name="text" rows="5" required
        placeholder="How did it work out? Quality, fit, install, anything other shoppers should know."><?= $zr_e($_POST['text'] ?? '') ?></textarea>
    </div>
    <fieldset class="mb-3">
      <legend class="form-label">Would you recommend it?</legend>
      <label><input type="radio" name="recommend" value="1"> Yes</label>
      <label class="ms-3"><input type="radio" name="recommend" value="0"> No</label>
    </fieldset>
    <?php if (ZenxReviewsManager::flag('ZENX_REVIEWS_PHOTOS', true)) { ?>
    <div class="mb-3 zenx-rev-photo-fields">
      <label class="form-label">Photos (optional, up to <?= (int)ZenxReviewsManager::setting('ZENX_REVIEWS_MAX_PHOTOS', '3') ?>)</label>
      <div>
        <label class="btn btn-outline-primary rounded-pill">📷 Take a photo
          <input type="file" name="photo_camera[]" accept="image/*" capture="environment" hidden>
        </label>
        <label class="btn btn-outline-primary rounded-pill">Upload a picture
          <input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple hidden>
        </label>
      </div>
      <div class="zenx-rev-photo-preview"></div>
    </div>
    <?php } ?>
    <?php if (!$zr_logged_in) { ?>
    <div class="mb-3">
      <label class="form-label" for="zr-name">Your name</label>
      <input class="form-control" id="zr-name" name="name" required value="<?= $zr_e($_POST['name'] ?? '') ?>">
      <div class="form-text">Shown as first name + last initial.</div>
    </div>
    <div class="mb-3">
      <label class="form-label" for="zr-email">Email (never shown)</label>
      <input class="form-control" type="email" id="zr-email" name="email" required
             value="<?= $zr_e($_POST['email'] ?? ($zr_token_data['email'] ?? '')) ?>">
    </div>
    <?php } ?>
    <button type="submit" class="btn btn-primary rounded-pill">Post Review</button>
  </form>
  <script>
  document.querySelectorAll('.zenx-rev-photo-fields input[type=file]').forEach(function(input){
    input.addEventListener('change', function(){
      var box = document.querySelector('.zenx-rev-photo-preview');
      Array.prototype.forEach.call(input.files, function(file){
        var img = document.createElement('img');
        img.src = URL.createObjectURL(file);
        img.alt = 'Review photo preview';
        box.appendChild(img);
      });
    });
  });
  </script>
  <?php } ?>
<?php } else { ?>
  <h1>Customer Reviews</h1>
  <?php
    $zr_latest = ZenxReviewsManager::latest(20);
    if ($zr_latest === []) {
        echo '<p>No reviews yet. Bought something from us? Open the product and be the first to review it.</p>';
    }
    foreach ($zr_latest as $zr_row) echo ZenxReviewsManager::reviewCard($zr_row, true);
  ?>
  <?php if ($zr_google !== '') { ?>
    <p><a href="<?= $zr_e($zr_google) ?>" target="_blank" rel="noopener">Read or write reviews on Google</a></p>
  <?php } ?>
<?php } ?>
</div>
