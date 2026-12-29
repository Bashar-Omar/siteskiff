<?php
namespace SiteSkiff\Lab;

defined( 'ABSPATH' ) || exit;

/** Bound parameter count and packet size independently of table size. */
final class ReplicaBatch {
	private array $values = array();
	private int $bytes = 0;
	private int $rows = 0;
	private int $limit;
	private ?\mysqli_stmt $statement = null;
	private int $width = 0;

	public function __construct( private \mysqli $db, private string $table, private int $columns, int $packet ) {
		$this->limit = min( 262144, intdiv( $packet, 2 ) );
	}

	public function append( array $row ): void {
		$size = $this->columns * 16;
		foreach ( $row as $value ) {
			$size += strlen( (string) $value );
		}
		if ( $this->rows && ( 128 === $this->rows || $size + $this->bytes > $this->limit || count( $this->values ) + $this->columns > 8192 ) ) {
			$this->flush();
		}
		foreach ( $row as $value ) {
			$this->values[] = $value;
		}
		++$this->rows;
		$this->bytes += $size;
	}

	public function flush(): void {
		if ( ! $this->rows ) {
			return;
		}
		if ( $this->width !== $this->rows ) {
			$group = '(' . implode( ',', array_fill( 0, $this->columns, '?' ) ) . ')';
			$this->statement = $this->db->prepare( 'INSERT INTO ' . $this->table . ' VALUES ' . implode( ',', array_fill( 0, $this->rows, $group ) ) );
			$this->width = $this->rows;
		}
		$this->statement->execute( $this->values );
		PrivateFile::check( $this->statement->affected_rows === $this->rows, 'insert_count' );
		$this->values = array();
		$this->rows = $this->bytes = 0;
	}
}
