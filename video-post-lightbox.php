<?php
/**
 * Video Post YouTube Lightbox.
 * Code Snippets: paste everything BELOW the opening PHP tag.
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'mvl_parse_youtube' ) ) {

	define( 'MVL_META', '_mvl_youtube_url' );
	define( 'MVL_CACHE', 'mvl_video_index' );

	/**
	 * Parse a YouTube URL.
	 *
	 * @param string $url Raw URL.
	 * @return array|null Video ID, Shorts flag and start time, or null if invalid.
	 */
	function mvl_parse_youtube( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return null;
		}
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			$url = 'https://' . ltrim( $url, '/' );
		}

		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) ) {
			return null;
		}

		$host  = preg_replace( '/^(www\.|m\.|music\.)/', '', strtolower( $parts['host'] ) );
		$path  = isset( $parts['path'] ) ? trim( $parts['path'], '/' ) : '';
		$query = array();
		if ( ! empty( $parts['query'] ) ) {
			parse_str( $parts['query'], $query );
		}

		$id    = '';
		$short = false;

		if ( 'youtu.be' === $host ) {
			$id = strtok( $path, '/' );
		} elseif ( in_array( $host, array( 'youtube.com', 'youtube-nocookie.com' ), true ) ) {
			if ( 'watch' === $path && isset( $query['v'] ) && is_string( $query['v'] ) ) {
				$id = $query['v'];
			} elseif ( preg_match( '#^(shorts|embed|live)/([^/]+)#', $path, $m ) ) {
				$id    = $m[2];
				$short = 'shorts' === $m[1];
			}
		}

		if ( ! is_string( $id ) || ! preg_match( '/^[A-Za-z0-9_-]{11}$/D', $id ) ) {
			return null;
		}

		// Optional start time: t=90, t=90s, t=1m30s or start=90.
		$start = 0;
		$time  = isset( $query['t'] ) ? $query['t'] : ( isset( $query['start'] ) ? $query['start'] : '' );
		if ( is_string( $time ) && preg_match( '/^(?:(\d+)h)?(?:(\d+)m)?(?:(\d+)s?)?$/', $time, $t ) ) {
			$start = 3600 * (int) ( $t[1] ?? 0 ) + 60 * (int) ( $t[2] ?? 0 ) + (int) ( $t[3] ?? 0 );
		}

		return array(
			'id'    => $id,
			'short' => $short,
			'start' => $start,
		);
	}

	/**
	 * Video data for a published or draft video-format post.
	 *
	 * @param int|WP_Post $post Post.
	 * @return array|null
	 */
	function mvl_get_video( $post ) {
		$post = get_post( $post );
		if ( ! $post || 'post' !== $post->post_type || $post->post_password || ! has_post_format( 'video', $post ) ) {
			return null;
		}
		return mvl_parse_youtube( get_post_meta( $post->ID, MVL_META, true ) );
	}

	/* ---------- Setup and editor field ---------- */

	// Make sure the theme offers the Video format, keeping its other formats.
	add_action(
		'after_setup_theme',
		function () {
			$support = get_theme_support( 'post-formats' );
			$formats = is_array( $support ) ? $support[0] : array();
			if ( ! in_array( 'video', $formats, true ) ) {
				$formats[] = 'video';
				add_theme_support( 'post-formats', $formats );
			}
		},
		100
	);

	add_action(
		'init',
		function () {
			register_post_meta(
				'post',
				MVL_META,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => false,
					'sanitize_callback' => 'esc_url_raw',
					'auth_callback'     => function ( $allowed, $key, $post_id ) {
						return current_user_can( 'edit_post', $post_id );
					},
				)
			);
		}
	);

	add_action(
		'add_meta_boxes_post',
		function () {
			add_meta_box(
				'mvl_box',
				'Video lightbox',
				function ( $post ) {
					$url = get_post_meta( $post->ID, MVL_META, true );
					wp_nonce_field( 'mvl_save_' . $post->ID, 'mvl_nonce' );
					?>
					<p><label for="mvl_youtube_url">YouTube URL</label></p>
					<input type="url" class="widefat" id="mvl_youtube_url" name="mvl_youtube_url"
						value="<?php echo esc_attr( $url ); ?>" placeholder="https://youtu.be/…">
					<p class="description">Used only when the post format is Video.</p>
					<?php if ( $url && ! mvl_parse_youtube( $url ) ) : ?>
						<p style="color:#b32d2e">This is not a recognised YouTube video URL, so the lightbox is off for this post.</p>
					<?php endif; ?>
					<?php
				},
				'post',
				'side'
			);
		}
	);

	add_action(
		'save_post_post',
		function ( $post_id ) {
			if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
				return;
			}
			if ( ! isset( $_POST['mvl_nonce'], $_POST['mvl_youtube_url'] )
				|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mvl_nonce'] ) ), 'mvl_save_' . $post_id )
				|| ! current_user_can( 'edit_post', $post_id ) ) {
				return;
			}
			$url = esc_url_raw( trim( wp_unslash( $_POST['mvl_youtube_url'] ) ) );
			if ( '' === $url ) {
				delete_post_meta( $post_id, MVL_META );
			} else {
				update_post_meta( $post_id, MVL_META, wp_slash( $url ) );
			}
		}
	);

	/* ---------- Cached index of video posts ---------- */

	function mvl_flush_cache() {
		delete_transient( MVL_CACHE );
	}
	add_action( 'save_post', 'mvl_flush_cache', 20 );
	add_action( 'deleted_post', 'mvl_flush_cache' );
	add_action( 'set_object_terms', 'mvl_flush_cache' );
	add_action( 'permalink_structure_changed', 'mvl_flush_cache' );
	foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $mvl_hook ) {
		add_action(
			$mvl_hook,
			function ( $meta_id, $post_id, $key ) {
				if ( MVL_META === $key ) {
					mvl_flush_cache();
				}
			},
			10,
			3
		);
	}

	function mvl_get_index() {
		$index = get_transient( MVL_CACHE );
		if ( is_array( $index ) ) {
			return $index;
		}
		$posts = get_posts(
			array(
				'post_type'        => 'post',
				'post_status'      => 'publish',
				'has_password'     => false,
				'posts_per_page'   => -1,
				'no_found_rows'    => true,
				'suppress_filters' => false,
				'meta_key'         => MVL_META,
				'tax_query'        => array(
					array(
						'taxonomy' => 'post_format',
						'field'    => 'slug',
						'terms'    => array( 'post-format-video' ),
					),
				),
			)
		);
		$index = array();
		foreach ( $posts as $post ) {
			$video = mvl_get_video( $post );
			if ( $video ) {
				$video['url']   = get_permalink( $post );
				$video['title'] = html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' );
				$index[]        = $video;
			}
		}
		set_transient( MVL_CACHE, $index, 12 * HOUR_IN_SECONDS );
		return $index;
	}

	/* ---------- Load assets only when a video post link is generated ---------- */

	function mvl_needed( $set = false ) {
		static $needed = false;
		if ( $set ) {
			$needed = true;
		}
		return $needed;
	}

	add_filter(
		'post_link',
		function ( $link, $post ) {
			if ( ! is_admin() && ! mvl_needed() && mvl_get_video( $post ) ) {
				mvl_needed( true );
			}
			return $link; // The permalink itself is never changed (safe for SEO and feeds).
		},
		20,
		2
	);

	add_action(
		'wp_footer',
		function () {
			// Skip the Elementor editor preview. The mvl_always_load filter is for cached or AJAX-only listings.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( $_GET['elementor-preview'] ) || ( ! mvl_needed() && ! apply_filters( 'mvl_always_load', false ) ) ) {
				return;
			}
			$index = mvl_get_index();
			if ( ! $index ) {
				return;
			}

			$css = <<<'CSS'
html.mvl-lock{overflow:hidden}
.mvl-trigger{cursor:pointer}
#mvl-dialog{--mvl-w:min(92vw,1100px,calc((100vh - 120px) * 16 / 9));box-sizing:border-box;width:var(--mvl-w);max-width:none;max-height:none;margin:auto;padding:0;border:0;background:transparent;overflow:visible;color:#fff}
#mvl-dialog.mvl-short{--mvl-w:min(92vw,420px,calc((100vh - 120px) * 9 / 16))}
#mvl-dialog::backdrop{background:rgba(8,10,14,.9)}
#mvl-dialog .mvl-frame{aspect-ratio:16/9;background:#000;border-radius:10px;overflow:hidden;box-shadow:0 24px 80px rgba(0,0,0,.55)}
#mvl-dialog.mvl-short .mvl-frame{aspect-ratio:9/16}
#mvl-dialog iframe{display:block;width:100%;height:100%;border:0}
#mvl-dialog .mvl-close{position:absolute;right:0;bottom:calc(100% + 10px);width:44px;height:44px;min-width:0;margin:0;padding:0;border:0;border-radius:50%;background:#fff;color:#111;font:400 28px/44px Arial,sans-serif;box-shadow:none;cursor:pointer}
#mvl-dialog .mvl-close:focus-visible{outline:3px solid #6cb4ff;outline-offset:2px}
@media (prefers-reduced-motion:no-preference){#mvl-dialog[open]{animation:mvl-in .18s ease-out}@keyframes mvl-in{from{opacity:0;transform:scale(.97)}}}
CSS;

			$js = <<<'JS'
(function () {
	'use strict';
	if (window.mvlReady || !window.HTMLDialogElement) { return; }
	window.mvlReady = true;

	function safeDecode(s) {
		try { return decodeURIComponent(s); } catch (e) { return s; }
	}
	function key(href) {
		var u = new URL(href, location.href);
		var p = u.searchParams.get('p');
		return u.host.replace(/^www\./, '') + safeDecode(u.pathname).replace(/\/+$/, '') + (p ? '?p=' + p : '');
	}
	function clean(s) {
		return (s || '').replace(/\s+/g, ' ').trim().toLowerCase();
	}

	var videos = new Map();
	window.mvlVideos.forEach(function (v) { videos.set(key(v.url), v); });

	// A link counts if it is a thumbnail or a title, not "Read more", comments or share links.
	function isTitleOrThumb(a, video) {
		if (a.closest('.mvl-trigger')) { return true; }
		if (a.closest('#wpadminbar, .post-navigation, .nav-links')) { return false; }
		if (a.querySelector('img, picture')) { return true; }
		if (clean(a.textContent) === '' || a.closest('.elementor-widget-image, .elementor-widget-icon')) { return true; }
		if (a.matches('[class*="thumbnail"], [class*="featured-image"], [class*="post-image"]') ||
			a.closest('.elementor-post__thumbnail, .post-thumbnail, .wp-block-post-featured-image')) { return true; }
		if (a.closest('h1, h2, h3, h4, h5, h6, .entry-title, .post-title, .elementor-post__title, .elementor-heading-title, .wp-block-post-title, .wp-block-latest-posts__post-title')) { return true; }
		if (getComputedStyle(a).backgroundImage.indexOf('url(') !== -1) { return true; }
		return clean(a.textContent) === clean(video.title);
	}

	// The video post a link points to, if any.
	function find(a) {
		try {
			if (new URL(a.href, location.href).hash) { return null; }
			return videos.get(key(a.href)) || null;
		} catch (err) { return null; }
	}
	function findIn(el) {
		var links = el.querySelectorAll('a[href]');
		for (var i = 0; i < links.length; i++) {
			var v = find(links[i]);
			if (v) { return v; }
		}
		return null;
	}

	var dialog, frame;

	function build() {
		dialog = document.createElement('dialog');
		dialog.id = 'mvl-dialog';
		dialog.innerHTML = '<button type="button" class="mvl-close" aria-label="Close video">&times;</button><div class="mvl-frame"></div>';
		frame = dialog.querySelector('.mvl-frame');
		dialog.querySelector('.mvl-close').addEventListener('click', function () { dialog.close(); });
		// Clicks on the backdrop target the dialog element itself.
		dialog.addEventListener('click', function (e) {
			if (e.target === dialog) { dialog.close(); }
		});
		// Fires for the button, backdrop and Escape. Removing the iframe stops playback.
		dialog.addEventListener('close', function () {
			frame.textContent = '';
			document.documentElement.classList.remove('mvl-lock');
		});
		document.body.appendChild(dialog);
	}

	function open(video) {
		if (!dialog) { build(); }
		var iframe = document.createElement('iframe');
		iframe.src = 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent(video.id) +
			'?autoplay=1&rel=0&playsinline=1' + (video.start ? '&start=' + Number(video.start) : '');
		iframe.title = video.title || 'YouTube video';
		iframe.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
		iframe.allowFullscreen = true;
		iframe.referrerPolicy = 'strict-origin-when-cross-origin';
		frame.textContent = '';
		frame.appendChild(iframe);
		dialog.classList.toggle('mvl-short', !!video.short);
		dialog.setAttribute('aria-label', iframe.title);
		document.documentElement.classList.add('mvl-lock');
		if (!dialog.open) { dialog.showModal(); }
	}

	// One delegated listener in the capture phase: runs before theme handlers
	// and also covers content added later (load more, sliders, popups).
	document.addEventListener('click', function (e) {
		if (e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) { return; }
		if (!e.target.closest) { return; }
		var a = e.target.closest('a[href]');
		var video = null;
		if (a) {
			video = find(a);
			if (video && !isTitleOrThumb(a, video)) { video = null; }
		} else if (!e.target.closest('button, input, select, textarea, label')) {
			// A .mvl-trigger section without its own link: use the video post linked inside it or in its loop card.
			var box = e.target.closest('.mvl-trigger');
			if (box) {
				var card = box.closest('.e-loop-item, .elementor-post, article');
				video = findIn(box) || (card && findIn(card));
			}
		}
		if (!video) { return; }
		e.preventDefault();
		e.stopPropagation();
		open(video);
	}, true);
}());
JS;

			wp_register_style( 'mvl-lightbox', false, array(), '1.0.2' );
			wp_add_inline_style( 'mvl-lightbox', $css );
			wp_enqueue_style( 'mvl-lightbox' );

			wp_register_script( 'mvl-lightbox', false, array(), '1.0.2', true );
			wp_add_inline_script( 'mvl-lightbox', 'window.mvlVideos = ' . wp_json_encode( $index, JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
			wp_add_inline_script( 'mvl-lightbox', $js );
			wp_enqueue_script( 'mvl-lightbox' );
		},
		5
	);
}
