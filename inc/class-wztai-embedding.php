<?php
/**
 * Offline embedding: character/word n-gram hashing (hashing trick) + cosine.
 *
 * Gives the plugin semantic-ish retrieval with zero external API calls.
 * Latin words are hashed as tokens; CJK runs produce unigrams (weight 0.5)
 * and bigrams (weight 1.0), which matches Chinese keyword overlap well.
 *
 * @package WZT_AI_Support
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hashing embedding + vector math.
 */
class WZT_AI_Embedding {

	/**
	 * Embed text into a fixed-dimension L2-normalized vector.
	 *
	 * @param string $text Input text.
	 * @param int    $dim  Vector dimensions (default 512).
	 * @return float[]
	 */
	public static function hash_embed( $text, $dim = 512 ) {
		$dim = max( 64, min( 4096, (int) $dim ) );
		$text = mb_strtolower( (string) $text, 'UTF-8' );
		$vec  = array_fill( 0, $dim, 0.0 );

		// Latin / numeric tokens.
		if ( preg_match_all( '/[a-z0-9]+/u', $text, $m ) ) {
			foreach ( $m[0] as $tok ) {
				if ( strlen( $tok ) < 2 ) {
					continue;
				}
				$vec[ self::hash_token( $tok, $dim ) ] += 1.0;
			}
		}

		// CJK runs: unigrams + bigrams.
		if ( preg_match_all( '/[\x{4e00}-\x{9fa5}]+/u', $text, $m2 ) ) {
			foreach ( $m2[0] as $run ) {
				$len = mb_strlen( $run, 'UTF-8' );
				for ( $i = 0; $i < $len; $i++ ) {
					$uni = mb_substr( $run, $i, 1, 'UTF-8' );
					$vec[ self::hash_token( $uni, $dim ) ] += 0.5;
					if ( $i + 1 < $len ) {
						$bi = mb_substr( $run, $i, 2, 'UTF-8' );
						$vec[ self::hash_token( $bi, $dim ) ] += 1.0;
					}
				}
			}
		}

		// L2 normalize.
		$norm = 0.0;
		foreach ( $vec as $v ) {
			$norm += $v * $v;
		}
		$norm = sqrt( $norm );
		if ( $norm > 0 ) {
			foreach ( $vec as $k => $v ) {
				$vec[ $k ] = $v / $norm;
			}
		}
		return $vec;
	}

	/**
	 * Cosine similarity between two equal-length vectors.
	 *
	 * @param array $a Vector A.
	 * @param array $b Vector B.
	 * @return float
	 */
	public static function cosine( $a, $b ) {
		if ( ! is_array( $a ) || ! is_array( $b ) || count( $a ) !== count( $b ) ) {
			return 0.0;
		}
		$dot = 0.0;
		$na  = 0.0;
		$nb  = 0.0;
		foreach ( $a as $i => $v ) {
			$bv = isset( $b[ $i ] ) ? $b[ $i ] : 0.0;
			$dot += $v * $bv;
			$na  += $v * $v;
			$nb  += $bv * $bv;
		}
		if ( $na <= 0 || $nb <= 0 ) {
			return 0.0;
		}
		return $dot / ( sqrt( $na ) * sqrt( $nb ) );
	}

	/**
	 * FNV-1a 32-bit hash mapped into [0, dim).
	 *
	 * @param string $tok Token.
	 * @param int    $dim Dimensions.
	 * @return int
	 */
	protected static function hash_token( $tok, $dim ) {
		$h   = 2166136261;
		$len = strlen( $tok );
		for ( $i = 0; $i < $len; $i++ ) {
			$h ^= ord( $tok[ $i ] );
			$h = ( $h * 16777619 ) & 0xFFFFFFFF;
		}
		return $h % $dim;
	}
}