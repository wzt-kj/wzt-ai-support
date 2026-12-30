<?php
/**
 * Content extraction + semantic chunking + file parsing.
 *
 * @package WZT_AI_Support
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Chunker: turns posts / products / uploaded files into embedding-ready chunks.
 */
class WZT_AI_Chunker {

	/**
	 * Plain text of a post/page (title + categories + content).
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function post_text( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return '';
		}
		$text  = $post->post_title . "\n\n";
		$cats  = get_the_category( $post_id );
		if ( $cats && ! is_wp_error( $cats ) ) {
			$names = wp_list_pluck( $cats, 'name' );
			$text .= implode( ' / ', $names ) . "\n\n";
		}
		$content = strip_shortcodes( $post->post_content );
		$content = str_replace( array( '</p>', '</li>', '</h1>', '</h2>', '</h3>', '</h4>', '<br>' ), "\n", $content );
		$text .= wp_strip_all_tags( $content, true );
		return self::normalize( $text );
	}

	/**
	 * Plain text of a WooCommerce product (title + descriptions + attributes + price).
	 *
	 * @param int $product_id Product post ID.
	 * @return string
	 */
	public static function product_text( $product_id ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return '';
		}
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return '';
		}
		$lines   = array( $product->get_name() );
		$short   = $product->get_short_description();
		$long    = $product->get_description();
		if ( $short ) {
			$lines[] = wp_strip_all_tags( $short, true );
		}
		if ( $long ) {
			$lines[] = wp_strip_all_tags( $long, true );
		}
		// Attributes: global + custom.
		$attrs = $product->get_attributes();
		if ( $attrs ) {
			foreach ( $attrs as $attr ) {
				if ( $attr->is_taxonomy() ) {
					$terms = wc_get_product_terms( $product_id, $attr->get_name(), array( 'fields' => 'names' ) );
					if ( $terms ) {
						$lines[] = $attr->get_name() . ': ' . implode( ', ', $terms );
					}
				} else {
					$lines[] = $attr->get_name() . ': ' . implode( ', ', $attr->get_value_terms() );
				}
			}
		}
		$price = $product->get_price();
		if ( '' !== $price && null !== $price ) {
			$lines[] = wztai_t( '价格', 'Price' ) . ': ' . wp_strip_all_tags( wc_price( $price ) );
		}
		return self::normalize( implode( "\n\n", $lines ) );
	}

	/**
	 * Parse an uploaded file into plain text.
	 *
	 * @param string $path Absolute file path.
	 * @return string|WP_Error Text or error.
	 */
	public static function file_text( $path ) {
		if ( ! is_readable( $path ) ) {
			return new WP_Error( 'wztai_file_unreadable', wztai_t( '文件不可读', 'File is not readable' ) );
		}
		$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );

		if ( in_array( $ext, array( 'txt', 'md', 'markdown', 'csv' ), true ) ) {
			$raw = file_get_contents( $path ); // phpcs:ignore
			$enc = mb_detect_encoding( $raw, array( 'UTF-8', 'GB18030', 'GB2312' ), true ); // phpcs:ignore
			if ( $enc && 'UTF-8' !== $enc ) {
				$raw = mb_convert_encoding( $raw, 'UTF-8', $enc );
			}
			return self::normalize( $raw );
		}

		if ( 'docx' === $ext ) {
			return self::docx_text( $path );
		}

		if ( 'pdf' === $ext ) {
			return self::pdf_text( $path );
		}

		return new WP_Error( 'wztai_file_type', wztai_t( '不支持的文件类型', 'Unsupported file type' ) );
	}

	/**
	 * Extract text from DOCX via ZipArchive (no external dependency).
	 *
	 * @param string $path File path.
	 * @return string|WP_Error
	 */
	protected static function docx_text( $path ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'wztai_no_ziparchive', wztai_t( '服务器缺少 ZipArchive 扩展，无法解析 DOCX', 'ZipArchive extension missing; cannot parse DOCX' ) );
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path ) ) {
			return new WP_Error( 'wztai_docx_open', wztai_t( 'DOCX 文件无法打开', 'Cannot open DOCX file' ) );
		}
		$xml = $zip->getFromName( 'word/document.xml' );
		$zip->close();
		if ( false === $xml ) {
			return new WP_Error( 'wztai_docx_xml', wztai_t( 'DOCX 内容解析失败', 'DOCX content parse failed' ) );
		}
		$xml = str_replace( array( '</w:p>', '<w:br/>' ), "\n", $xml );
		$xml = str_replace( '</w:tab>', "\t", $xml );
		$text = wp_strip_all_tags( $xml, true );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		return self::normalize( $text );
	}

	/**
	 * Best-effort pure-PHP PDF text extraction (uncompressed + FlateDecode
	 * streams, Tj/TJ operators). Complex/encrypted PDFs may fail; the caller
	 * surfaces a friendly error.
	 *
	 * @param string $path File path.
	 * @return string|WP_Error
	 */
	protected static function pdf_text( $path ) {
		$raw = file_get_contents( $path ); // phpcs:ignore
		if ( false === $raw ) {
			return new WP_Error( 'wztai_pdf_read', wztai_t( 'PDF 读取失败', 'PDF read failed' ) );
		}
		if ( false !== strpos( $raw, '/Encrypt' ) ) {
			return new WP_Error( 'wztai_pdf_encrypted', wztai_t( '加密 PDF 暂不支持，请解除密码后再上传', 'Encrypted PDFs are not supported yet' ) );
		}

		$texts = array();
		$offset = 0;
		while ( false !== ( $start = strpos( $raw, 'stream', $offset ) ) ) {
			$end = strpos( $raw, 'endstream', $start );
			if ( false === $end ) {
				break;
			}
			$data = substr( $raw, $start + 6, $end - $start - 6 );
			$offset = $end + 9;
			// Try FlateDecode.
			$decoded = @gzinflate( ltrim( $data ) ); // phpcs:ignore
			$payload = ( false === $decoded ) ? $data : $decoded;
			// Extract text-showing operators: (string) Tj  and  [(a)(b)] TJ
			if ( preg_match_all( '/\(((?:\\\\.|[^\\\\()])*)\)\s*Tj/u', $payload, $m ) ) {
				$texts = array_merge( $texts, $m[1] );
			}
			if ( preg_match_all( '/\[((?:[^\[\]]|\\\\.)*)\]\s*TJ/u', $payload, $m2 ) ) {
				foreach ( $m2[1] as $arr ) {
					if ( preg_match_all( '/\(((?:\\\\.|[^\\\\()])*)\)/u', $arr, $m3 ) ) {
						$texts = array_merge( $texts, $m3[1] );
					}
				}
			}
		}
		$text = implode( ' ', $texts );
		$text = str_replace( array( '\\(', '\\)', '\\\\', '\\n', '\\r', '\\t' ), array( '(', ')', '\\', "\n", "\n", ' ' ), $text );
		$text = self::normalize( $text );
		if ( mb_strlen( $text, 'UTF-8' ) < 20 ) {
			return new WP_Error( 'wztai_pdf_empty', wztai_t( 'PDF 文本提取失败（可能是扫描件或特殊编码），请改传 Word/TXT/Markdown', 'PDF text extraction failed (scanned or special encoding). Please upload Word/TXT/Markdown instead' ) );
		}
		return $text;
	}

	/**
	 * Split text into chunks with overlap, respecting sentences.
	 *
	 * @param string $text    Source text.
	 * @param int    $max     Max chars per chunk.
	 * @param int    $overlap Overlap chars carried into next chunk.
	 * @return string[]
	 */
	public static function chunk( $text, $max = 800, $overlap = 100 ) {
		$text = self::normalize( $text );
		if ( '' === trim( $text ) ) {
			return array();
		}
		$max     = max( 200, (int) $max );
		$overlap = min( max( 0, (int) $overlap ), (int) floor( $max / 2 ) );

		$sentences = self::split_sentences( $text );
		$chunks    = array();
		$buf       = '';

		foreach ( $sentences as $sent ) {
			// Hard-split oversized sentences.
			while ( mb_strlen( $sent, 'UTF-8' ) > $max ) {
				if ( '' !== $buf ) {
					$chunks[] = $buf;
					$buf      = '';
				}
				$chunks[] = mb_substr( $sent, 0, $max, 'UTF-8' );
				$sent     = mb_substr( $sent, $max, null, 'UTF-8' );
			}
			if ( '' === $buf ) {
				$buf = $sent;
			} elseif ( mb_strlen( $buf, 'UTF-8' ) + mb_strlen( $sent, 'UTF-8' ) + 1 <= $max ) {
				$buf .= "\n" . $sent;
			} else {
				$chunks[] = $buf;
				$buf      = ( $overlap > 0 ) ? self::tail( $buf, $overlap ) . "\n" . $sent : $sent;
			}
		}
		if ( '' !== trim( $buf ) ) {
			$chunks[] = $buf;
		}
		return array_values( array_filter( array_map( 'trim', $chunks ) ) );
	}

	/**
	 * Normalize whitespace: CRLF, collapse blank lines, trim.
	 *
	 * @param string $text Input.
	 * @return string
	 */
	public static function normalize( $text ) {
		$text = str_replace( array( "\r\n", "\r" ), "\n", (string) $text );
		$text = preg_replace( '/[ \t]+/u', ' ', $text );
		$text = preg_replace( '/\n{3,}/u', "\n\n", $text );
		return trim( $text );
	}

	/**
	 * Split into sentences (CJK + Latin punctuation aware).
	 *
	 * @param string $text Input.
	 * @return string[]
	 */
	protected static function split_sentences( $text ) {
		// Split on hard newlines first (paragraph structure), then sentence enders.
		$parts = preg_split( '/\n+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		$out   = array();
		foreach ( $parts as $part ) {
			$part = trim( $part );
			if ( '' === $part ) {
				continue;
			}
			$sents = preg_split( '/(?<=[。！？!?；;])/u', $part, -1, PREG_SPLIT_NO_EMPTY );
			foreach ( $sents as $s ) {
				$s = trim( $s );
				if ( '' !== $s ) {
					$out[] = $s;
				}
			}
		}
		return $out;
	}

	/**
	 * Last $n chars of a string (sentence-boundary preferred).
	 *
	 * @param string $str Input.
	 * @param int    $n   Chars.
	 * @return string
	 */
	protected static function tail( $str, $n ) {
		$len = mb_strlen( $str, 'UTF-8' );
		if ( $len <= $n ) {
			return $str;
		}
		$tail = mb_substr( $str, -$n, null, 'UTF-8' );
		// Prefer starting at a sentence boundary.
		if ( preg_match( '/[。！？!?；;]/u', $tail, $m, PREG_OFFSET_CAPTURE ) ) {
			$tail = mb_substr( $tail, $m[0][1] + 1, null, 'UTF-8' );
		}
		return $tail;
	}
}