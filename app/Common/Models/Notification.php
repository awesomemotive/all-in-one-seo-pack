<?php
namespace AIOSEO\Plugin\Common\Models;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use AIOSEO\Plugin\Common\Admin\Notices\Review as ReviewNotice;

/**
 * The Notification DB Model.
 *
 * @since 4.0.0
 */
class Notification extends Model {
	/**
	 * The name of the table in the database, without the prefix.
	 *
	 * @since 4.0.0
	 *
	 * @var string
	 */
	protected $table = 'aioseo_notifications';

	/**
	 * An array of fields to set to null if already empty when saving to the database.
	 *
	 * @since 4.0.0
	 *
	 * @var array
	 */
	protected $nullFields = [
		'start',
		'end',
		'notification_id',
		'notification_name',
		'button1_label',
		'button1_action',
		'button2_label',
		'button2_action'
	];

	/**
	 * Fields that should be json encoded on save and decoded on get.
	 *
	 * @since 4.0.0
	 *
	 * @var array
	 */
	protected $jsonFields = [ 'level' ];

	/**
	 * Fields that should be boolean values.
	 *
	 * @since 4.0.0
	 *
	 * @var array
	 */
	protected $booleanFields = [ 'dismissed' ];

	/**
	 * Fields that should be hidden when serialized.
	 *
	 * @var array
	 */
	protected $hidden = [ 'id' ];

	/**
	 * An array of fields attached to this resource.
	 *
	 * @since 4.0.0
	 *
	 * @var array
	 */
	protected $columns = [
		'id',
		'slug',
		'addon',
		'title',
		'content',
		'type',
		'level',
		'notification_id',
		'notification_name',
		'start',
		'end',
		'button1_label',
		'button1_action',
		'button2_label',
		'button2_action',
		'dismissed',
		'new',
		'created',
		'updated'
	];

	/**
	 * The tags and attributes allowed in remote notification content.
	 *
	 * @since 5.0.6.2
	 *
	 * @var array
	 */
	private static $remoteAllowedHtml = [
		'p'      => [ 'class' => true ],
		'br'     => [],
		'strong' => [ 'class' => true ],
		'b'      => [ 'class' => true ],
		'em'     => [ 'class' => true ],
		'i'      => [ 'class' => true ],
		'ul'     => [ 'class' => true ],
		'ol'     => [ 'class' => true ],
		'li'     => [ 'class' => true ],
		'span'   => [ 'class' => true ],
		'a'      => [
			'href'   => true,
			'target' => true,
			'rel'    => true,
			'class'  => true
		],
		'img'    => [
			'src'    => true,
			'alt'    => true,
			'class'  => true,
			'width'  => true,
			'height' => true
		]
	];

	/**
	 * The notification types a remote notification can have.
	 *
	 * @since 5.0.6.2
	 *
	 * @var array
	 */
	private static $remoteTypes = [ 'info', 'success', 'warning', 'error' ];

	/**
	 * Per-request cache of all notification records, keyed by ID.
	 * null = not yet loaded; array = loaded (may be empty).
	 *
	 * @since 5.0.2
	 *
	 * @var array<int, Notification>|null
	 */
	private static $notificationsCache = null;

	/**
	 * Get the list of notifications.
	 *
	 * @since 4.1.3
	 *
	 * @param  bool  $reset Whether or not to reset the notifications.
	 * @return array        An array of notifications.
	 */
	public static function getNotifications( $reset = true ) {
		static $notifications = null;
		if ( null !== $notifications ) {
			return $notifications;
		}

		$notifications = [
			'active'    => self::getAllActiveNotifications(),
			'new'       => self::getNewNotifications( $reset ),
			'dismissed' => self::getAllDismissedNotifications()
		];

		return $notifications;
	}

	/**
	 * Get an array of active notifications.
	 *
	 * @since 4.0.0
	 *
	 * @return array An array of active notifications.
	 */
	public static function getAllActiveNotifications() {
		static $activeNotifications = null;
		if ( null !== $activeNotifications ) {
			return $activeNotifications;
		}

		$staticNotifications = self::getStaticNotifications();
		$notifications       = array_values( json_decode( wp_json_encode( self::getActiveNotifications() ), true ) );

		$activeNotifications = ! empty( $staticNotifications )
			? array_merge( $staticNotifications, $notifications )
			: $notifications;

		return $activeNotifications;
	}

	/**
	 * Get all new notifications. After retrieving them, this will reset them.
	 * This means that calling this method twice will result in no results
	 * the second time. The only exception is to pass false as a reset variable to prevent it.
	 *
	 * @since 4.1.3
	 *
	 * @param  bool  $reset Whether or not to reset the new notifications.
	 * @return array        An array of new notifications if any exist.
	 */
	public static function getNewNotifications( $reset = true ) {
		static $newNotifications = null;
		if ( null !== $newNotifications ) {
			return $newNotifications;
		}

		$notifications = self::getCachedNotifications();

		$now    = gmdate( 'Y-m-d H:i:s' );
		$new    = [];
		$hasNew = false;
		foreach ( $notifications as $notification ) {
			if ( 1 !== (int) $notification->new ) {
				continue;
			}

			$hasNew = true;
			if ( ! $notification->dismissed && self::isWithinDisplayWindow( $notification, $now ) ) {
				$new[] = $notification;
			}
		}

		$newNotifications = self::filterNotifications( $new );

		if ( $reset && $hasNew ) {
			self::resetNewNotifications();
		}

		return $newNotifications;
	}

	/**
	 * Resets all new notifications.
	 *
	 * @since 4.1.3
	 *
	 * @return void
	 */
	public static function resetNewNotifications() {
		aioseo()->core->db
			->update( 'aioseo_notifications' )
			->where( 'new', 1 )
			->set( 'new', 0 )
			->run();

		if ( null !== self::$notificationsCache ) {
			foreach ( self::$notificationsCache as $notification ) {
				$notification->new = 0;
			}
		}
	}

	/**
	 * Returns all static notifications.
	 *
	 * @since 4.1.2
	 *
	 * @return array An array of static notifications.
	 */
	public static function getStaticNotifications() {
		$staticNotifications = [];
		$notifications       = [
			'unlicensed-addons',
			'review'
		];

		foreach ( $notifications as $notification ) {
			switch ( $notification ) {
				case 'review':
					// If they intentionally dismissed the main notification, we don't show the repeat one.
					$originalDismissed = get_user_meta( get_current_user_id(), ReviewNotice::DISMISSED_META_KEY, true );
					if ( ReviewNotice::DISMISSED_CLOSED !== $originalDismissed ) {
						break;
					}

					$dismissed = get_user_meta( get_current_user_id(), ReviewNotice::NOTIFICATION_DISMISSED_META_KEY, true );
					if ( ReviewNotice::DISMISSED_OPTED_OUT === $dismissed ) {
						break;
					}

					if ( ! empty( $dismissed ) && $dismissed > time() ) {
						break;
					}

					$activated = aioseo()->internalOptions->internal->firstActivated( time() );
					if ( $activated > strtotime( '-20 days' ) ) {
						break;
					}

					$isV3                  = get_option( 'aioseop_options' ) || get_option( 'aioseo_options_v3' );
					$staticNotifications[] = [
						'slug'      => 'notification-' . $notification,
						'component' => 'notifications-' . $notification . ( $isV3 ? '' : '2' )
					];
					break;
				case 'unlicensed-addons':
					$unlicensedAddons = aioseo()->addons->unlicensedAddons();
					if ( empty( $unlicensedAddons['addons'] ) ) {
						break;
					}

					$staticNotifications[] = [
						'slug'      => 'notification-' . $notification,
						'component' => 'notifications-' . $notification,
						'addons'    => $unlicensedAddons['addons'],
						'message'   => $unlicensedAddons['message']
					];
					break;
			}
		}

		return $staticNotifications;
	}

	/**
	 * Retrieve active notifications.
	 *
	 * @since 4.0.0
	 *
	 * @return array An array of active notifications or empty.
	 */
	protected static function getActiveNotifications() {
		$notifications = self::getCachedNotifications();

		$now    = gmdate( 'Y-m-d H:i:s' );
		$active = [];
		foreach ( $notifications as $notification ) {
			if ( ! $notification->dismissed && self::isWithinDisplayWindow( $notification, $now ) ) {
				$active[] = $notification;
			}
		}

		return self::filterNotifications( $active );
	}

	/**
	 * Get an array of dismissed notifications.
	 *
	 * @since 4.0.0
	 *
	 * @return array An array of dismissed notifications.
	 */
	protected static function getAllDismissedNotifications() {
		return array_values( json_decode( wp_json_encode( self::getDismissedNotifications() ), true ) );
	}

	/**
	 * Retrieve dismissed notifications.
	 *
	 * @since 4.0.0
	 *
	 * @return array An array of dismissed notifications or empty.
	 */
	protected static function getDismissedNotifications() {
		static $dismissedNotifications = null;
		if ( null !== $dismissedNotifications ) {
			return $dismissedNotifications;
		}

		$notifications = self::getCachedNotifications();

		$dismissed = [];
		foreach ( $notifications as $notification ) {
			if ( $notification->dismissed ) {
				$dismissed[] = $notification;
			}
		}

		usort( $dismissed, function( $a, $b ) {
			return strcmp( (string) $b->updated, (string) $a->updated );
		} );

		$dismissedNotifications = self::filterNotifications( $dismissed );

		return $dismissedNotifications;
	}

	/**
	 * Returns a notification by its name.
	 *
	 * @since 4.0.0
	 *
	 * @param  string       $name The notification name.
	 * @return Notification       The notification.
	 */
	public static function getNotificationByName( $name ) {
		$notifications = self::getCachedNotifications();

		foreach ( $notifications as $notification ) {
			if ( $name === $notification->notification_name ) {
				return $notification;
			}
		}

		return new self();
	}

	/**
	 * Stores a new notification in the DB.
	 *
	 * @since 4.0.0
	 *
	 * @param  array        $fields       The fields.
	 * @return Notification $notification The notification.
	 */
	public static function addNotification( $fields ) {
		// Set the dismissed status to false.
		$fields['dismissed'] = 0;

		$notification = new self();
		$notification->set( $fields );
		$notification->save();

		return $notification;
	}

	/**
	 * Deletes a notification by its name.
	 *
	 * @since 4.0.0
	 *
	 * @param  string $name The notification name.
	 * @return void
	 */
	public static function deleteNotificationByName( $name ) {
		aioseo()->core->db
			->delete( 'aioseo_notifications' )
			->where( 'notification_name', $name )
			->run();

		if ( null !== self::$notificationsCache ) {
			foreach ( self::$notificationsCache as $id => $notification ) {
				if ( $name === $notification->notification_name ) {
					unset( self::$notificationsCache[ $id ] );
				}
			}
		}
	}

	/**
	 * Saves the notification and keeps the per-request cache in sync.
	 *
	 * @since 5.0.2
	 *
	 * @return void
	 */
	public function save() {
		parent::save();

		if ( null === self::$notificationsCache || empty( $this->id ) ) {
			return;
		}

		// Update an existing cached row in place; drop the cache for a brand-new row
		// so the next read reloads it in the correct start/created sort order.
		if ( array_key_exists( $this->id, self::$notificationsCache ) ) {
			self::$notificationsCache[ $this->id ] = $this;

			return;
		}

		self::$notificationsCache = null;
	}

	/**
	 * Deletes the notification and removes it from the per-request cache.
	 *
	 * @since 5.0.2
	 *
	 * @return null
	 */
	public function delete() {
		$id     = $this->id;
		$result = parent::delete();

		if ( null !== self::$notificationsCache && ! empty( $id ) ) {
			unset( self::$notificationsCache[ $id ] );
		}

		return $result;
	}

	/**
	 * Loads every notification row into the per-request cache with a single query.
	 *
	 * NOTE: Callers share these instances; mutate only via save(), which re-syncs the cache.
	 *
	 * @since 5.0.2
	 *
	 * @return array The cached notifications, keyed by ID.
	 */
	private static function getCachedNotifications() {
		if ( null === self::$notificationsCache ) {
			self::$notificationsCache = aioseo()->core->db
				->start( 'aioseo_notifications' )
				->orderBy( 'start DESC' )
				->orderBy( 'created DESC' )
				->run()
				->models( 'AIOSEO\\Plugin\\Common\\Models\\Notification' );
		}

		return self::$notificationsCache;
	}

	/**
	 * Determines whether a notification is within its start/end display window.
	 *
	 * @since 5.0.2
	 *
	 * @param  Notification $notification The notification.
	 * @param  string       $now          The current UTC datetime (Y-m-d H:i:s).
	 * @return bool                        Whether the notification is currently displayable.
	 */
	private static function isWithinDisplayWindow( $notification, $now ) {
		$hasStarted  = empty( $notification->start ) || $notification->start <= $now;
		$hasNotEnded = empty( $notification->end ) || $notification->end >= $now;

		return $hasStarted && $hasNotEnded;
	}

	/**
	 * Filters the notifications based on the targeted plan levels.
	 *
	 * @since 4.0.0
	 *
	 * @param  array $notifications          The notifications
	 * @return array $remainingNotifications The remaining notifications.
	 */
	protected static function filterNotifications( $notifications ) {
		$remainingNotifications = [];
		foreach ( $notifications as $notification ) {
			// If announcements are disabled and this is an announcement, skip adding it and move on.
			if (
				! aioseo()->options->advanced->announcements &&
				'success' === $notification->type
			) {
				continue;
			}

			// If this is an addon notification and the addon is disabled, skip adding it and move on.
			if ( ! empty( $notification->addon ) && ! aioseo()->addons->getLoadedAddon( $notification->addon ) ) {
				continue;
			}

			$levels = $notification->level;
			if ( ! is_array( $levels ) ) {
				$levels = empty( $notification->level ) ? [ 'all' ] : [ $notification->level ];
			}

			foreach ( $levels as $level ) {
				if ( ! aioseo()->notices->validateType( $level ) ) {
					continue 2;
				}
			}

			$remainingNotifications[] = self::sanitizeStoredRemoteNotification( $notification );
		}

		return $remainingNotifications;
	}

	/**
	 * Returns a sanitized copy of a stored notification if it came from the remote feed.
	 *
	 * @since 5.0.6.2
	 *
	 * @param  Notification $notification The notification.
	 * @return Notification               The (sanitized) notification.
	 */
	private static function sanitizeStoredRemoteNotification( $notification ) {
		if ( empty( $notification->notification_id ) ) {
			return $notification;
		}

		$fields = [];
		foreach ( [ 'title', 'content', 'type', 'level', 'start', 'end', 'button1_label', 'button1_action', 'button2_label', 'button2_action' ] as $field ) {
			$fields[ $field ] = $notification->$field;
		}

		// Clone so the shared instances are not changed.
		$notification = clone $notification;
		foreach ( self::sanitizeRemoteFields( $fields ) as $field => $value ) {
			$notification->$field = $value;
		}

		return $notification;
	}

	/**
	 * Sanitizes the fields of a notification from the remote feed.
	 *
	 * @since 5.0.6.2
	 *
	 * @param  array $fields The notification fields, keyed by column name.
	 * @return array         The sanitized fields.
	 */
	public static function sanitizeRemoteFields( $fields ) {
		foreach ( $fields as $field => $value ) {
			switch ( $field ) {
				case 'title':
					$fields[ $field ] = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
					break;
				case 'content':
					$fields[ $field ] = is_scalar( $value ) ? self::sanitizeRemoteContent( (string) $value ) : '';
					break;
				case 'type':
					$fields[ $field ] = in_array( $value, self::$remoteTypes, true ) ? $value : 'info';
					break;
				case 'level':
					$fields[ $field ] = is_array( $value )
						? array_values( array_map( 'sanitize_text_field', array_filter( $value, 'is_scalar' ) ) )
						: sanitize_text_field( (string) $value );
					break;
				case 'start':
				case 'end':
					$isValid          = is_string( $value ) && preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value ) && false !== strtotime( $value );
					$fields[ $field ] = $isValid ? $value : null;
					break;
				case 'button1_label':
				case 'button2_label':
					$label            = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
					$fields[ $field ] = '' !== $label ? $label : null;
					break;
				case 'button1_action':
				case 'button2_action':
					// Any site is allowed, but the internal "http://action#" and "http://route#" forms can't come from the feed.
					$url              = is_string( $value ) && preg_match( '#^https?://#i', trim( $value ) ) ? esc_url_raw( trim( $value ), [ 'http', 'https' ] ) : '';
					$fields[ $field ] = '' !== $url && ! self::isInternalButtonUrl( $url ) ? $url : null;
					break;
			}
		}

		return $fields;
	}

	/**
	 * Checks whether a remote button URL has no host or is one of the internal "action" and "route" forms.
	 *
	 * @since {next}
	 *
	 * @param  string $url The URL.
	 * @return bool        Whether the URL has to be dropped.
	 */
	private static function isInternalButtonUrl( $url ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );

		return '' === $host || in_array( $host, [ 'action', 'route' ], true );
	}

	/**
	 * Sanitizes the HTML content of a remote notification.
	 *
	 * NOTE: kses protocols apply to every URL attribute, so data: URIs are allowed there and then removed again from everything but image sources.
	 *
	 * @since 5.0.6.2
	 *
	 * @param  string $content The content.
	 * @return string          The sanitized content.
	 */
	private static function sanitizeRemoteContent( $content ) {
		$protocols = [ 'http', 'https', 'mailto', 'data' ];
		$content   = wp_kses( $content, self::$remoteAllowedHtml, $protocols );

		$content = preg_replace_callback( '/<(a|img)\b([^>]*)>/i', function ( $matches ) use ( $protocols ) {
			$isImage    = 'img' === strtolower( $matches[1] );
			$attributes = [];
			foreach ( wp_kses_hair( $matches[2], $protocols ) as $attribute ) {
				$name  = strtolower( $attribute['name'] );
				$value = trim( $attribute['value'] );

				if ( ! $isImage && 'href' === $name && ! preg_match( '#^(https?|mailto):#i', $value ) ) {
					continue;
				}

				if ( $isImage && 'src' === $name && ! preg_match( '#^(https?://|data:image/(png|jpeg|gif|webp|svg\+xml);base64,[a-z0-9+/]++={0,2}$)#i', $value ) ) {
					continue;
				}

				$attributes[] = $attribute['whole'];
			}

			$slash = '/' === substr( rtrim( $matches[2] ), -1 ) ? ' /' : '';

			return '<' . $matches[1] . ( $attributes ? ' ' . implode( ' ', $attributes ) : '' ) . $slash . '>';
		}, $content );

		return is_string( $content ) ? $content : '';
	}
}