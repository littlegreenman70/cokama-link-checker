<?php
/**
 * Results table of checked links.
 *
 * @package Cokama\LinkChecker
 */

namespace Cokama\LinkChecker\Admin;

use Cokama\LinkChecker\Support\Status;
use Cokama\LinkChecker\Support\Store;

/**
 * WP_List_Table of checked links.
 */
final class LinksTable extends \WP_List_Table {

	/**
	 * Set list table args. WP_List_Table must already be loaded.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'cokama_lc_link',
				'plural'   => 'cokama_lc_links',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Column titles.
	 *
	 * @return array<string,string>
	 */
	public function get_columns() {
		return array(
			'url'          => __( 'URL', 'cokama-link-checker' ),
			'status'       => __( 'Status', 'cokama-link-checker' ),
			'anchor'       => __( 'Anchor', 'cokama-link-checker' ),
			'post'         => __( 'In', 'cokama-link-checker' ),
			'last_checked' => __( 'Last checked', 'cokama-link-checker' ),
		);
	}

	/**
	 * No sortable columns in this table.
	 *
	 * @return array<string,string>
	 */
	protected function get_sortable_columns() {
		return array();
	}

	/**
	 * Status-group filter links with counts.
	 *
	 * @return array<string,string>
	 */
	protected function get_views() {
		$counts  = Store::group_counts();
		$current = 'all';
		if ( isset( $_GET['_wpnonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_GET['_wpnonce'] ) ), 'cokama_lc_results' ) ) {
			$current = isset( $_GET['status_group'] ) ? sanitize_key( wp_unslash( (string) $_GET['status_group'] ) ) : 'all';
		}
		$views  = array();
		$labels = array(
			'all'                    => __( 'All', 'cokama-link-checker' ),
			Status::GROUP_BROKEN     => Status::label( Status::GROUP_BROKEN ),
			Status::GROUP_SERVER     => Status::label( Status::GROUP_SERVER ),
			Status::GROUP_UNVERIFIED => Status::label( Status::GROUP_UNVERIFIED ),
			Status::GROUP_REDIRECTED => Status::label( Status::GROUP_REDIRECTED ),
			Status::GROUP_OK         => Status::label( Status::GROUP_OK ),
			Status::GROUP_UNCHECKED  => Status::label( Status::GROUP_UNCHECKED ),
			Status::GROUP_IGNORED    => Status::label( Status::GROUP_IGNORED ),
		);
		foreach ( $labels as $key => $label ) {
			$count         = isset( $counts[ $key ] ) ? (int) $counts[ $key ] : 0;
			$url           = wp_nonce_url( remove_query_arg( 'paged', add_query_arg( 'status_group', $key ) ), 'cokama_lc_results' );
			$class         = $current === $key ? ' class="current"' : '';
			$views[ $key ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
				esc_url( $url ),
				$class,
				esc_html( $label ),
				$count
			);
		}
		return $views;
	}

	/**
	 * Load the current page of rows.
	 *
	 * @return void
	 */
	public function prepare_items() {
		$per_page = 20;
		$paged    = $this->get_pagenum();
		$group    = 'all';
		$search   = '';
		if ( isset( $_REQUEST['_wpnonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_REQUEST['_wpnonce'] ) ), 'cokama_lc_results' ) ) {
			$group  = isset( $_GET['status_group'] ) ? sanitize_key( wp_unslash( (string) $_GET['status_group'] ) ) : 'all';
			$search = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['s'] ) ) : '';
		}
		$args                  = array(
			'status_group' => $group,
			's'            => $search,
			'paged'        => $paged,
			'per_page'     => $per_page,
		);
		$total                 = Store::count( $args );
		$this->items           = Store::query( $args );
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * URL column with Recheck and Ignore actions.
	 *
	 * @param array<string,mixed> $item Item.
	 * @return string
	 */
	public function column_url( $item ) {
		$url     = isset( $item['url'] ) ? (string) $item['url'] : '';
		$id      = isset( $item['id'] ) ? (int) $item['id'] : 0;
		$ignored = ! empty( $item['ignored'] );
		$actions = array(
			'recheck' => '<button type="button" class="button-link" data-cokama-lc-recheck="' . esc_attr( (string) $id ) . '">' . esc_html__( 'Recheck', 'cokama-link-checker' ) . '</button>',
		);
		if ( $ignored ) {
			$actions['unignore'] = '<button type="button" class="button-link" data-cokama-lc-unignore="' . esc_attr( (string) $id ) . '">' . esc_html__( 'Stop ignoring', 'cokama-link-checker' ) . '</button>';
		} else {
			$actions['ignore'] = '<button type="button" class="button-link" data-cokama-lc-ignore="' . esc_attr( (string) $id ) . '">' . esc_html__( 'Ignore', 'cokama-link-checker' ) . '</button>';
		}
		return '<a href="' . esc_url( $url ) . '">' . esc_html( $url ) . '</a>' . $this->row_actions( $actions, false );
	}

	/**
	 * Status group, code chain and final URL.
	 *
	 * @param array<string,mixed> $item Item.
	 * @return string
	 */
	public function column_status( $item ) {
		$group = isset( $item['status_group'] ) ? (string) $item['status_group'] : Status::GROUP_UNCHECKED;
		$code  = isset( $item['status_code'] ) ? (string) $item['status_code'] : '';
		$final = isset( $item['final_url'] ) ? (string) $item['final_url'] : '';
		$out   = esc_html( Status::label( $group ) );
		if ( '' !== $code ) {
			$out .= ' <code>' . esc_html( $code ) . '</code>';
		}
		if ( '' !== $final ) {
			$out .= '<br /><span class="description">' . esc_html( $final ) . '</span>';
		}
		return $out;
	}

	/**
	 * Anchor text.
	 *
	 * @param array<string,mixed> $item Item.
	 * @return string
	 */
	public function column_anchor( $item ) {
		return esc_html( isset( $item['anchor_text'] ) ? (string) $item['anchor_text'] : '' );
	}

	/**
	 * Post or menu item the link was found in.
	 *
	 * @param array<string,mixed> $item Item.
	 * @return string
	 */
	public function column_post( $item ) {
		$post_id = isset( $item['post_id'] ) ? (int) $item['post_id'] : 0;
		$type    = isset( $item['object_type'] ) ? (string) $item['object_type'] : 'post';
		if ( 'menu' === $type ) {
			return esc_html__( 'Menu item', 'cokama-link-checker' );
		}
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return '-' . (string) $post_id;
		}
		$edit  = get_edit_post_link( $post_id, 'raw' );
		$view  = get_permalink( $post_id );
		$title = get_the_title( $post );
		$out   = esc_html( $title );
		$links = array();
		if ( is_string( $edit ) && '' !== $edit ) {
			$links[] = '<a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'cokama-link-checker' ) . '</a>';
		}
		if ( is_string( $view ) && '' !== $view ) {
			$links[] = '<a href="' . esc_url( $view ) . '">' . esc_html__( 'View', 'cokama-link-checker' ) . '</a>';
		}
		if ( $links ) {
			$out .= '<div class="row-actions">' . implode( ' | ', $links ) . '</div>';
		}
		return $out;
	}

	/**
	 * Last checked datetime, or a hyphen if never checked.
	 *
	 * @param array<string,mixed> $item Item.
	 * @return string
	 */
	public function column_last_checked( $item ) {
		$when = isset( $item['last_checked'] ) ? (string) $item['last_checked'] : '';
		if ( '' === $when ) {
			return '-';
		}
		return esc_html( $when );
	}

	/**
	 * Fallback for unknown columns.
	 *
	 * @param array<string,mixed> $item        Item.
	 * @param string              $column_name Column.
	 * @return string
	 */
	public function column_default( $item, $column_name ) {
		return isset( $item[ $column_name ] ) ? esc_html( (string) $item[ $column_name ] ) : '';
	}
}
