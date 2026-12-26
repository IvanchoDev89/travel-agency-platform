<?php
/**
 * Shared service reviews block (load + submit via REST).
 * Renders from the current global post; works for any tap_* service type.
 */
defined('ABSPATH') || exit;

$rev_type = get_post_type();
$rev_id   = get_the_ID();
?>

<div class="tap-acc-section tap-reviews-section" id="tap-reviews" data-service-type="<?php echo esc_attr($rev_type); ?>" data-service-id="<?php echo esc_attr($rev_id); ?>">
  <h2><?php _e('Reviews', 'travel-agency-platform'); ?> <span class="tap-reviews-count"></span></h2>
  <div class="tap-reviews-summary">
    <div class="tap-reviews-average">
      <span class="tap-reviews-avg-score">0.0</span>
      <div class="tap-reviews-avg-stars"></div>
      <span class="tap-reviews-avg-total"><?php echo esc_html__('0 reseñas', 'travel-agency-platform'); ?></span>
    </div>
  </div>
  <div class="tap-reviews-list">
    <div class="tap-skeleton-review">
      <div class="tap-skeleton tap-skeleton-avatar"></div>
      <div class="tap-skeleton-body">
        <div class="tap-skeleton tap-skeleton-text" style="width:40%"></div>
        <div class="tap-skeleton tap-skeleton-text" style="width:80%"></div>
        <div class="tap-skeleton tap-skeleton-text" style="width:60%"></div>
      </div>
    </div>
  </div>

  <?php if (is_user_logged_in()):
        $tap_can_review = class_exists('TAP_Reviews') && TAP_Reviews::can_review(get_current_user_id(), $rev_type, $rev_id);
    ?>
  <?php if ($tap_can_review): ?>
  <div class="tap-review-form-wrap">
    <h3><?php _e('Write a Review', 'travel-agency-platform'); ?></h3>
    <form class="tap-review-form">
      <input type="hidden" name="service_type" value="<?php echo esc_attr($rev_type); ?>">
      <input type="hidden" name="service_id" value="<?php echo esc_attr($rev_id); ?>">
      <div class="tap-review-stars">
        <label><?php _e('Your rating', 'travel-agency-platform'); ?></label>
        <div class="tap-star-input">
          <?php for ($i = 5; $i >= 1; $i--): ?>
          <input type="radio" name="rating" value="<?php echo $i; ?>" id="tap-star-<?php echo $i; ?>" <?php echo $i === 5 ? 'checked' : ''; ?>>
          <label for="tap-star-<?php echo $i; ?>" title="<?php echo esc_attr($i); ?> <?php echo esc_attr__('estrellas', 'travel-agency-platform'); ?>">&#9733;</label>
          <?php endfor; ?>
        </div>
      </div>
      <div class="tap-review-field">
        <label for="tap-review-title"><?php _e('Review title', 'travel-agency-platform'); ?></label>
        <input type="text" id="tap-review-title" name="title" class="tap-input" placeholder="<?php esc_attr_e('Summarize your experience', 'travel-agency-platform'); ?>">
      </div>
      <div class="tap-review-field">
        <label for="tap-review-content"><?php _e('Your review', 'travel-agency-platform'); ?></label>
        <textarea id="tap-review-content" name="content" class="tap-input" rows="4" required placeholder="<?php esc_attr_e('Tell others about your experience...', 'travel-agency-platform'); ?>"></textarea>
      </div>
      <button type="submit" class="tap-btn tap-btn-primary"><?php _e('Submit Review', 'travel-agency-platform'); ?></button>
      <span class="tap-review-msg"></span>
    </form>
  </div>
  <?php else: ?>
  <p class="tap-review-login"><?php echo esc_html__('Solo puedes dejar reseñas después de una reserva confirmada o completada.', 'travel-agency-platform'); ?></p>
  <?php endif; ?>
  <?php else: ?>
  <p class="tap-review-login"><?php printf(__('<a href="%s">Log in</a> to leave a review.', 'travel-agency-platform'), wp_login_url(get_permalink())); ?></p>
  <?php endif; ?>
</div>

