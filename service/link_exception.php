<?php
/**
 * Astronet Atlas
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace astronet\atlas\service;

/**
 * Fejl ved hentning. $permanent = prøv ikke igen.
 */
class link_exception extends \RuntimeException
{
	/** @var bool */
	public $permanent;

	public function __construct($message, $permanent)
	{
		parent::__construct($message);
		$this->permanent = $permanent;
	}
}
