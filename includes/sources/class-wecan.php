<?php
namespace MMI_Teach\Sources;

use MMI_Teach\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WECAN — the Wisconsin Education Career Access Network, the statewide K-12 application
 * system most Wisconsin districts and many private schools post to.
 *
 * Reads the public vacancy search (no account). The grid endpoint ignores its employer
 * filter, so this reads every posting in the state and leaves county filtering to Places;
 * that's a handful of requests per refresh.
 */
final class Wecan implements Source {

	private const BASE      = 'https://wecan.waspa.org';
	private const PAGE_SIZE = 500;

	/**
	 * Every WECAN position type, read off the public search form 2026-12-02: Administrator 1,
	 * Teacher 2, Therapists and Pupil Services 4, Assistant/Aide 5, Clerical 6, Computer Support 7,
	 * Custodial/Maintenance 8, Food Service 9, Community Recreation 10, Co-Curricula Advisory 14,
	 * Coach 16, Substitute Teachers 17, Bus Drivers/Transportation 18, Other 19, Nurse 20,
	 * Teacher Leader 21. Classifier::role() sorts them into teacher, substitute, aide and staff.
	 *
	 * Read as two searches: asked for all 16 at once (about 3,400 postings), WECAN's server runs
	 * past its 30-second limit on most pages and answers 403. Each group alone takes 12-20 s a page.
	 */
	private const POSITION_TYPES = array(
		'teaching' => array( 2, 21, 17, 5 ),
		'staff'    => array( 1, 4, 6, 7, 8, 9, 10, 14, 16, 18, 19, 20 ),
	);

	public function id(): string {
		return 'wecan';
	}

	public function label(): string {
		return 'WECAN';
	}

	public function home_url(): string {
		return self::BASE . '/';
	}

	public function fetch(): array {
		$rows = array();
		foreach ( self::POSITION_TYPES as $types ) {
			try {
				$rows += $this->read_grid( $types );
			} catch ( \UnexpectedValueException $e ) {
				// A posting opened or closed between pages shifts the paging; one fresh read settles it.
				$rows += $this->read_grid( $types );
			}
		}
		return array_values( $rows );
	}

	/**
	 * Every page of the grid for these position types, keyed by vacancy ID; throws when the count
	 * doesn't add up.
	 *
	 * @param int[] $types WECAN position type IDs.
	 */
	private function read_grid( array $types ): array {
		$rows  = array();
		$total = null;
		$page  = 1;
		do {
			$html = Http::post( self::BASE . '/Vacancy/ShowPublicSearchGrid', $this->grid_query( $page, $types ), 120 );
			if ( ! preg_match( '/Displaying\s+[\d,]+\s*-\s*[\d,]+\s+of\s+([\d,]+)\s+records/i', $html, $m ) ) {
				if ( stripos( $html, 'no-results' ) !== false || stripos( $html, 'No records' ) !== false ) {
					throw new \RuntimeException( 'WECAN returned no vacancies at all, which it never does; treating as an outage.' );
				}
				throw new \RuntimeException( 'WECAN results page had no record count; the page layout may have changed.' );
			}
			$total = (int) str_replace( ',', '', $m[1] );
			$batch = $this->parse_grid( $html );
			if ( ! $batch ) {
				break;
			}
			foreach ( $batch as $row ) {
				$rows[ $row['source_id'] ] = $row;
			}
			++$page;
		} while ( count( $rows ) < $total && $page <= 20 );

		if ( count( $rows ) !== $total ) {
			throw new \UnexpectedValueException( sprintf( 'WECAN said %d vacancies but %d were read.', $total, count( $rows ) ) );
		}
		return $rows;
	}

	public function fetch_details( string $source_id ): array {
		$html = Http::get( self::BASE . '/Vacancy/' . rawurlencode( $source_id ) );
		$dom  = new \DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR );
		libxml_clear_errors();
		$xpath  = new \DOMXPath( $dom );
		$values = array();
		foreach ( $xpath->query( '//div[contains(@class,"display-label")]/label[@for]' ) as $label ) {
			$box = $label->parentNode->nextSibling;
			while ( $box && XML_ELEMENT_NODE !== $box->nodeType ) {
				$box = $box->nextSibling;
			}
			if ( ! $box ) {
				continue;
			}
			$key = $label->getAttribute( 'for' );
			$items = $xpath->query( './/li', $box );
			// Only these two fields are lists; descriptions can contain bullet lists too.
			if ( in_array( $key, array( 'Licenses', 'AdditionalRequirements' ), true ) ) {
				$values[ $key ] = array_values( array_filter( array_map( static fn( $li ) => self::clean( $li->textContent ), iterator_to_array( $items ) ) ) );
			} else {
				$values[ $key ] = self::clean( $box->textContent );
			}
		}
		if ( ! $values ) {
			throw new \RuntimeException( "WECAN vacancy {$source_id} page had no details." );
		}

		$summary = $values['Description'] ?? '';
		// Where the description names a staffing agency ("Employer: Edustaff"), kept even when
		// the summary below is cut short.
		$agency_text = \MMI_Teach\Agencies::quotes( $summary );
		// Likewise where it states degree, license, certification or experience requirements.
		$req_text = \MMI_Teach\Requirements::quotes( $summary );
		if ( mb_strlen( $summary ) > 700 ) {
			$summary = rtrim( mb_substr( $summary, 0, 700 ) ) . '…';
		}
		$details = array_filter(
			array(
				'salary'     => $values['Salary'] ?? '',
				'licenses'   => $values['Licenses'] ?? array(),
				'materials'  => $values['AdditionalRequirements'] ?? array(),
				'openings'   => $values['NumberOfOpenings'] ?? '',
				'degree'     => $values['DegreeType'] ?? '',
				'contact'    => array_filter(
					array(
						'name'  => $values['ContactName'] ?? '',
						'title' => $values['ContactTitle'] ?? '',
						'email' => $values['ContactEmail'] ?? '',
						'phone' => $values['ContactPhone'] ?? '',
					)
				),
				'summary'     => $summary,
				'agency_text' => implode( ' ', $agency_text ),
				'req_text'    => implode( ' ', $req_text ),
			)
		);
		// "0 years" is a real answer (no experience needed), so it's kept outside the filter above.
		if ( isset( $values['YearsOfExperience'] ) && is_numeric( $values['YearsOfExperience'] ) ) {
			$details['experience'] = (int) $values['YearsOfExperience'];
		}
		return $details;
	}

	/**
	 * Form body for one page of the public grid; repeated keys need manual encoding.
	 *
	 * @param int[] $types WECAN position type IDs.
	 */
	private function grid_query( int $page, array $types ): string {
		$pairs = array(
			array( 'KeywordSearchField', '' ),
			array( 'pageNumber', (string) $page ),
			array( 'pageSize', (string) self::PAGE_SIZE ),
			array( 'actionTarget', 'PublicSearchGrid' ),
			array( 'sortField', 'VacancyId' ),
			array( 'isSortAscending', 'true' ),
			array( 'isMobile', 'false' ),
		);
		foreach ( $types as $type ) {
			$pairs[] = array( 'SelectedPositionTypes', (string) $type );
		}
		return implode( '&', array_map( static fn( $p ) => rawurlencode( $p[0] ) . '=' . rawurlencode( $p[1] ), $pairs ) );
	}

	private function parse_grid( string $html ): array {
		$rows = array();
		if ( ! preg_match_all( '#<tr[^>]*>(.*?)</tr>#s', $html, $trs ) ) {
			return $rows;
		}
		foreach ( $trs[1] as $tr ) {
			if ( ! preg_match_all( '#data-label="([^"]+)"[^>]*>(.*?)</td>#s', $tr, $cells, PREG_SET_ORDER ) ) {
				continue; // Header row.
			}
			$c = array();
			foreach ( $cells as [ , $label, $value ] ) {
				$c[ $label ] = self::clean( $value );
			}
			$id = $c['VacancyId'] ?? '';
			if ( ! ctype_digit( $id ) ) {
				continue;
			}
			$close  = $c['CloseDate'] ?? '';
			$rows[] = array(
				'source'        => $this->id(),
				'source_id'     => $id,
				'title'         => $c['PositionTitle'] ?? '',
				'employer'      => $c['Employer'] ?? '',
				'location'      => $c['Location'] ?? '',
				'position_type' => $c['PositionType'] ?? '',
				'appointment'   => $c['AppointmentType'] ?? '',
				'posted_date'   => self::date( $c['CreatedDateString'] ?? '' ),
				'updated_date'  => self::date( $c['UpdatedDateString'] ?? '' ),
				'start_text'    => $c['StartDate'] ?? '',
				'close_text'    => $close,
				'close_date'    => self::date( $close ),
				'url'           => self::BASE . '/Vacancy/' . $id,
				'apply_url'     => self::BASE . '/Vacancy/Apply/' . $id,
			);
		}
		return $rows;
	}

	private static function clean( string $html ): string {
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( preg_replace( '/\s+/u', ' ', $text ) );
	}

	/** "10/19/2026" => "2026-10-19"; anything else => null. */
	private static function date( string $text ): ?string {
		if ( preg_match( '#^(\d{1,2})/(\d{1,2})/(\d{4})$#', trim( $text ), $m ) && checkdate( (int) $m[1], (int) $m[2], (int) $m[3] ) ) {
			return sprintf( '%04d-%02d-%02d', $m[3], $m[1], $m[2] );
		}
		return null;
	}
}
