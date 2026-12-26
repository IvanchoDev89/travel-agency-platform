jQuery(document).ready(function($) {
  var tapI18n = window.tapI18n || {};
  var $sec = $('.tap-reviews-section');
  if (!$sec.length) return;

  var serviceId = $sec.data('service-id');
  var serviceType = $sec.data('service-type');
  var restBase = ((window.tap_ajax && tap_ajax.rest_url) || '/wp-json/tap/v1/').replace(/\/$/, '');
  var $list = $sec.find('.tap-reviews-list');
  var $avgScore = $sec.find('.tap-reviews-avg-score');
  var $avgStars = $sec.find('.tap-reviews-avg-stars');
  var $avgTotal = $sec.find('.tap-reviews-avg-total');
  var $count = $sec.find('.tap-reviews-count');
  var $form = $sec.find('.tap-review-form');
  var $msg = $sec.find('.tap-review-msg');

  function starHtml(score) {
    var s = '';
    for (var i = 1; i <= 5; i++) {
      s += (i <= Math.round(score || 0)) ? '★' : '☆';
    }
    return s;
  }

  $.getJSON(restBase + '/reviews/' + serviceType + '/' + serviceId, function(reviews) {
    $list.empty();
    if (!reviews.length) {
      $list.html('<p class="tap-reviews-empty">' + (tapI18n.reviewsEmptyShare || 'Aún no hay reseñas. Sé el primero en compartir tu experiencia.') + '</p>');
    }
    var sum = 0;
    $.each(reviews, function(i, r) {
      sum += parseFloat(r.rating);
      var avatar = $('<div class="tap-review-avatar">').text((r.user_name || 'U').charAt(0).toUpperCase());
      var stars = $('<div class="tap-review-stars-read">').html(starHtml(r.rating));
      var body = $('<div class="tap-review-body">');
      if (r.title) body.append($('<div class="tap-review-title">').text(r.title));
      body.append($('<p class="tap-review-text">').text(r.content));
      if (r.image_urls && r.image_urls.length) {
        var gal = $('<div class="tap-review-images">');
        r.image_urls.forEach(function(u){ gal.append($('<img>').attr('src', u).attr('alt', '').attr('loading','lazy').attr('decoding','async')); });
        body.append(gal);
      }
      var meta = $('<div class="tap-review-meta">').text(r.user_name + ' · ' + new Date(r.created_at).toLocaleDateString());
      if (parseInt(r.is_verified, 10) === 1) meta.append('<span class="tap-review-verified">' + (tapI18n.reviewVerified || 'Reseña verificada') + '</span>');
      body.append(meta);
      $('<div class="tap-review-item">').append(avatar, $('<div class="tap-review-main">').append(stars, body)).appendTo($list);
      if (r.reply) {
        var replyWrap = $('<div class="tap-review-reply">');
        replyWrap.append($('<strong class="tap-review-reply-author">').text(r.reply_author + ' · ' + new Date(r.reply_at).toLocaleDateString()));
        replyWrap.append($('<p>').text(r.reply));
        $list.find('.tap-review-item').last().find('.tap-review-main').append(replyWrap);
      }
    });
    var avg = reviews.length ? (sum / reviews.length) : 0;
    $avgScore.text(avg.toFixed(1));
    $avgStars.html(starHtml(avg));
    $avgTotal.text(reviews.length + ' ' + (reviews.length === 1 ? (tapI18n.reviewOne || 'reseña') : (tapI18n.reviewMany || 'reseñas')));
    $count.text('(' + reviews.length + ')');
  });

  if ($form.length) {
    $form.on('submit', function(e) {
      e.preventDefault();
      var btn = $form.find('button[type=submit]');
      btn.prop('disabled', true);
      var rating = $form.find('input[name=rating]:checked').val();
      var data = {
        service_type: $form.find('input[name=service_type]').val(),
        service_id: $form.find('input[name=service_id]').val(),
        rating: rating,
        title: $form.find('input[name=title]').val(),
        content: $form.find('textarea[name=content]').val(),
      };
      var reviewId = new URLSearchParams(window.location.search).get('tap_review_id');
      if (reviewId) data.booking_id = parseInt(reviewId, 10) || 0;
      $.ajax({
        url: restBase + '/review',
        method: 'POST',
        data: JSON.stringify(data),
        contentType: 'application/json',
        dataType: 'json',
        headers: { 'X-WP-Nonce': tap_ajax.rest_nonce },
      }).done(function(res) {
        $msg.addClass('tap-error').removeClass('tap-success').hide();
        $msg.removeClass('tap-error').addClass('tap-success').text(res.message || (tapI18n.reviewSubmitted || 'Review submitted')).show();
        $form.find('textarea[name=content]').val('');
        $form.find('input[name=title]').val('');
      }).fail(function(x) {
        var msg = x.responseJSON && x.responseJSON.message ? x.responseJSON.message : (tapI18n.reviewError2 || 'Error al enviar la reseña');
        $msg.removeClass('tap-success').addClass('tap-error').text(msg).show();
      }).always(function() { btn.prop('disabled', false); });
    });
  }

  var params = new URLSearchParams(window.location.search);
  var ref = params.get('tap_review');
  if (ref) {
    $sec.find('.tap-review-form-wrap').css('border-color', '#f59e0b').css('background', '#fffbeb');
    $sec.prepend('<p class="tap-review-thanks">' + (tapI18n.reviewThanks || 'Gracias por tu estancia (%s). ¡Cuéntanos cómo fue tu experiencia!').replace('%s', ref) + '</p>');
    setTimeout(function() { $sec[0].scrollIntoView({ behavior: 'smooth' }); }, 400);
  }
});
