<?php
namespace AIOSEO\Plugin\Common\Schema\Graphs;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * BreadcrumbList graph class.
 *
 * @since 4.0.0
 */
class BreadcrumbList extends Graph {
	/**
	 * Returns the graph data.
	 *
	 * @since   4.0.0
	 * @version 5.0.7 Drop crumb labels that aren't text.
	 *
	 * @return array The graph data.
	 */
	public function get() {
		$breadcrumbs = aioseo()->breadcrumbs->frontend->getBreadcrumbs() ?? [];
		if ( ! $breadcrumbs ) {
			return [];
		}

		// Set the position for each breadcrumb.
		$position = 1;
		foreach ( $breadcrumbs as $k => $breadcrumb ) {
			if ( ! isset( $breadcrumb['position'] ) ) {
				$breadcrumbs[ $k ]['position'] = $position;
			}
			$position++;
		}

		$trailLength = count( $breadcrumbs );
		if ( ! $trailLength ) {
			return [];
		}

		// Resolve breadcrumb tags only in format-based crumbs so the schema matches the visible
		// breadcrumbs. Post-title, term, author and date crumbs carry plain text (e.g. get_the_title())
		// and must not be re-parsed — a '#' in a title would otherwise be matched as a breadcrumb tag.
		$formatBased = [ 'prefix', 'postTypeArchive', 'search', 'notFound', 'paged' ];
		foreach ( $breadcrumbs as $k => $breadcrumb ) {
			// A crumb added through the aioseo_breadcrumbs_trail filter can carry any value as its label.
			if ( isset( $breadcrumb['label'] ) && ! is_scalar( $breadcrumb['label'] ) ) {
				$breadcrumbs[ $k ]['label'] = '';
				continue;
			}

			if ( in_array( $breadcrumb['type'] ?? '', $formatBased, true ) ) {
				$label = aioseo()->breadcrumbs->tags->replaceTags( $breadcrumb['label'] ?? '', $breadcrumb );
				$label = aioseo()->helpers->decodeHtmlEntities( $label );

				// Tag values can carry visitor input (the search query), so keep the schema cleaner from parsing smart tags in them.
				$breadcrumbs[ $k ]['label'] = aioseo()->tags->escapeTags( $label );
			}
		}

		$listItems = [];
		foreach ( $breadcrumbs as $breadcrumb ) {
			if ( empty( $breadcrumb['link'] ) || ! is_scalar( $breadcrumb['link'] ) ) {
				continue;
			}

			$listItem = [
				'@type'    => 'ListItem',
				'@id'      => $breadcrumb['link'] . '#listItem',
				'position' => $breadcrumb['position'],
				'name'     => $breadcrumb['label'] ?? ''
			];

			// Don't add "item" prop for last crumb.
			if ( $trailLength !== $breadcrumb['position'] ) {
				$listItem['item'] = $breadcrumb['link'];
			}

			if ( 1 === $trailLength ) {
				$listItems[] = $listItem;
				continue;
			}

			if ( $trailLength > $breadcrumb['position'] && ! empty( $breadcrumbs[ $breadcrumb['position'] ]['label'] ) ) {
				$listItem['nextItem'] = [
					'@type' => 'ListItem',
					'@id'   => ( $breadcrumbs[ $breadcrumb['position'] ]['link'] ?? '' ) . '#listItem',
					'name'  => $breadcrumbs[ $breadcrumb['position'] ]['label'],
				];
			}

			if ( 1 < $breadcrumb['position'] && ! empty( $breadcrumbs[ $breadcrumb['position'] - 2 ]['label'] ) ) {
				$listItem['previousItem'] = [
					'@type' => 'ListItem',
					'@id'   => ( $breadcrumbs[ $breadcrumb['position'] - 2 ]['link'] ?? '' ) . '#listItem',
					'name'  => $breadcrumbs[ $breadcrumb['position'] - 2 ]['label'],
				];
			}

			$listItems[] = $listItem;
		}

		$data = [
			'@type'           => 'BreadcrumbList',
			'@id'             => aioseo()->schema->context['url'] . '#breadcrumblist',
			'itemListElement' => $listItems
		];

		return $data;
	}
}