<?php
namespace MMI_Teach\Sources;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared pieces for single-employer job boards (an ATS that lists one school network's
 * openings, all job types mixed). Every school job is kept; titles give the role and, for
 * non-teaching jobs, WECAN's position type. WECAN doesn't need this: it sorts by position type.
 */
abstract class Board implements Source {

	/**
	 * Titles that are teaching positions, including the ones that only name a grade ("4th Grade",
	 * "4th Grade Maternity Leave Position") or a library media specialist…
	 */
	private const TEACHING = '/\b(teachers?|teaching position|educators?|instructors?|interventionist|reading specialist|special education|literacy coach|instructional coach|math coach|library media specialist|librarian|\d(st|nd|rd|th)?\s*grade|grades?\s*\d|kindergarten|long[- ]term sub(stitute)?)\b/i';

	/** …unless they're one of these. */
	private const NOT_TEACHING = '/\b(assistants?|aides?|aid|para|paraprofessionals?|supervisor|extended care|after[- ]?school|director|principal|dean|coordinator|manager|clc|group leader|student teach\w*|intern(ship)?|parent educator|associate teacher|recess|lunch|athletic|(basketball|football|soccer|volleyball|baseball|softball|track|lacrosse|swim\w*|tennis|golf|wrestling|cross country|dance|cheer\w*) coach)\b/i';

	/** Classroom aides: paraprofessionals and instructional, educational or special-education assistants… */
	private const AIDE = '/\b(para[- ]?(professional|educator)s?|paras?|(assistant|associate) teachers?|(teacher|teaching|instructional|educational|education|classroom|special ed(ucation)?|sped|program|student|bi-?lingual|learning|resource|4k|5k|preschool|kindergarten|early childhood|title i)\s*(assistants?|aides?|EAs?)|aides?|EAs?|educational support|1:1|ESP)\b/i';

	/** …but not health, transport, supervision, clerical, interpreting or care roles that WECAN files as aides too. */
	private const NOT_AIDE = '/\b(health|residential|aoda|attendance|cna|nurs\w*|medical|bus|transport\w*|driver|recess|lunch|cafeteria|playground|supervis\w*|monitor|clerk|secretar\w*|office|custod\w*|food|kitchen|after[- ]?school|kids club|extended (day|care)|before[- ]?(and[- ]?after[- ]?)?school|child ?care|daycare|interpreter|coach|library|media|family engagement|technology|security|behavior technician|rbt)\b/i';

	/** Postings that aren't one job: a general application, a student-teaching placement, an internship. */
	private const NOT_A_JOB = '/\b(general (job )?application|talent (pool|community)|student teach\w*|clinical placement|intern(ship)?s?)\b/i';

	/** A school named in a title or place ("St. Charles Parish School", "Bruce Guadalupe Elementary"). */
	private const SCHOOL_PLACE = '/\b(schools?|academy|elementary|middle|high)\b/i';

	public function fetch_details( string $source_id ): array {
		return array(); // These boards' list data is all the site uses.
	}

	/** 'teacher' (including substitute teachers), 'aide', or 'staff' for every other school job. */
	public static function role( string $title ): string {
		if ( self::is_aide( $title ) ) {
			return 'aide';
		}
		return self::is_teaching( $title ) ? 'teacher' : 'staff';
	}

	public static function is_teaching( string $title ): bool {
		// "Daily Substitute" is a teaching sub; "Substitute Custodian" names its own line of work.
		$sub = preg_match( '/\bsub(stitute)?s?\b/i', $title ) && 'Other' === self::staff_type( $title );
		return ( $sub || preg_match( self::TEACHING, $title ) ) && ! self::is_excluded( $title );
	}

	/** True for a posting that isn't a job opening (see NOT_A_JOB); every source drops these. */
	public static function not_a_job( string $title ): bool {
		return (bool) preg_match( self::NOT_A_JOB, $title );
	}

	/** True when a title or place names a school, for employers that also run non-school programs. */
	public static function names_school( string $text ): bool {
		return (bool) preg_match( self::SCHOOL_PLACE, $text );
	}

	/** A classroom aide or paraprofessional posting (including aide substitutes). */
	public static function is_aide( string $title ): bool {
		return (bool) preg_match( self::AIDE, $title ) && ! preg_match( self::NOT_AIDE, $title );
	}

	/** Support, leadership and athletics roles, even when "teacher" is in the title. */
	public static function is_excluded( string $title ): bool {
		return (bool) preg_match( self::NOT_TEACHING, $title );
	}

	/**
	 * Non-teaching titles => WECAN's position-type name for that kind of work, checked in this
	 * order: the line of work first ("Food Service Director" is food service, "Director of Extended
	 * Care" recreation), then leaders, then office roles ("Administrative Assistant" is clerical),
	 * then other managers and coordinators.
	 */
	private const STAFF_TYPES = array(
		array( 'Coach', '\\b(coach(es)?|coaching|athletic\\w*)\\b' ),
		array( 'Nurse', '\\b(nurs\\w*|rn|lpn|cna|health)\\b' ),
		array( 'Therapists and Pupil Services', '\\b(psycholog\\w*|neuropsycholog\\w*|social work\\w*|counsel(or|ors|ing)|therap\\w*|speech|audiolog\\w*|bcba|behavior\\w*|occupational|pupil services)\\b' ),
		array( 'Bus Drivers/Transportation', '\\b(bus|drivers?|transportation|van|fleet)\\b' ),
		array( 'Food Service', '\\b(food|cooks?|kitchen|cafeteria|nutrition|lunch\\w*|dish\\w*)\\b' ),
		array( 'Custodial/Maintenance', '\\b(custod\\w*|maintenance|facilit\\w*|housekeep\\w*|grounds|hvac|electrician|plumber|carpenter|painter|mechanic|engineer)\\b' ),
		array( 'Computer Support', '\\b(technolog\\w*|it|desktop|network|systems|computer|software|data|help ?desk)\\b' ),
		array( 'Community Recreation', '\\b(lifeguard|recreation|swim\\w*|aquatic\\w*|aerobics|fitness|extended (care|day)|after[- ]?school|before[- ]?school|clc|camp|youth program\\w*)\\b' ),
		array( 'Administrator', '\\b(principal|superintendent|dean|director|president|head of school|chief)\\b' ),
		array( 'Clerical', '\\b(secretar\\w*|clerks?|clerical|receptionist|administrative (assistant|associate)|office|bookkeep\\w*|accountant|accounting|payroll|registrar|admissions|enrollment|attendance|human resources|hr|finance|financial|billing|purchasing|student information)\\b' ),
		array( 'Co-Curricula Advisory', '\\b(advis[oe]r|club|activit(y|ies)|choreograph\\w*|forensics|yearbook)\\b' ),
		array( 'Administrator', '\\b(manager|coordinator|officer|supervisor|administrator)\\b' ),
	);

	/** WECAN's position-type names, so filters and the classifier treat every source alike. */
	protected static function position_type( string $title ): string {
		if ( self::is_aide( $title ) ) {
			return 'Assistant/Aide';
		}
		if ( self::is_teaching( $title ) ) {
			return preg_match( '/\bsub(stitute)?s?\b/i', $title ) ? 'Substitute Teachers' : 'Teacher';
		}
		return self::staff_type( $title );
	}

	/** The WECAN position type a non-teaching title belongs to; 'Other' when none fits. */
	public static function staff_type( string $title ): string {
		foreach ( self::STAFF_TYPES as [ $type, $pattern ] ) {
			if ( preg_match( '/' . $pattern . '/i', $title ) ) {
				return $type;
			}
		}
		return 'Other';
	}

	/** Builds a normalized row for any school job on the board. */
	protected function row( string $id, string $title, string $employer, string $location, array $extra = array() ): array {
		return array_merge(
			array(
				'source'        => $this->id(),
				'source_id'     => substr( $id, 0, 64 ),
				'title'         => self::clean( $title ),
				'employer'      => $employer,
				'location'      => self::clean( $location ),
				'position_type' => self::position_type( $title ),
				'appointment'   => '',
				'posted_date'   => null,
				'updated_date'  => null,
				'start_text'    => '',
				'close_text'    => '',
				'close_date'    => null,
				'url'           => '',
				'apply_url'     => '',
				'pay_text'      => '', // The board's own pay field, if it has one; Pay parses it.
				'req_text'      => '', // Quotes where the board's text states requirements (Requirements::quotes).
			),
			$extra
		);
	}

	/** Any date string or Unix-ms timestamp => Y-m-d (site time zone), or null. */
	protected static function date( string|int|float|null $value ): ?string {
		if ( null === $value || '' === $value ) {
			return null;
		}
		$ts = is_numeric( $value ) ? (int) ( $value > 1e11 ? $value / 1000 : $value ) : strtotime( (string) $value );
		return $ts ? wp_date( 'Y-m-d', $ts ) : null;
	}

	protected static function clean( string $html ): string {
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( preg_replace( '/\s+/u', ' ', $text ) );
	}

	protected static function appointment( string $text ): string {
		if ( preg_match( '/part[- ]?time/i', $text ) ) {
			return 'Part Time';
		}
		return preg_match( '/full[- ]?time/i', $text ) ? 'Full Time' : '';
	}
}
