<?php
/* Copyright (C) 2026		David M. Celekli		<318849139+davidcelekli@users.noreply.github.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 * or see https://www.gnu.org/
 */

/**
 *      \file       test/phpunit/CalculPriceTotalTest.php
 *		\ingroup    test
 *      \brief      PHPUnit test for calcul_price_total() (discounts, price base, negative lines, progress, multicurrency, local taxes, rounding options)
 *		\remarks	To run this script as CLI:  phpunit filename.php
 */

global $conf,$user,$langs,$db,$mysoc;
//define('TEST_DB_FORCE_TYPE','mysql');	// This is to force using mysql driver
//require_once 'PHPUnit/Autoload.php';
require_once dirname(__FILE__).'/CommonClassTest.class.php';
require_once dirname(__FILE__).'/../../htdocs/core/lib/price.lib.php';
require_once dirname(__FILE__).'/../../htdocs/societe/class/societe.class.php';

if (empty($user->id)) {
	print "Load permissions for admin user nb 1\n";
	$user->fetch(1);
	$user->loadRights();
}
$conf->global->MAIN_DISABLE_ALL_MAILS = 1;

$conf->global->MAIN_MAX_DECIMALS_UNIT = 5;
$conf->global->MAIN_MAX_DECIMALS_TOT = 2;

if (getDolGlobalString('MAIN_ROUNDING_RULE_TOT')) {
	print "Parameter MAIN_ROUNDING_RULE_TOT must be set to 0 or not set.\n";
	exit(1);
}

/**
 * Class for PHPUnit tests
 *
 * Expected values are computed by hand. Indexes of the array returned by calcul_price_total():
 * 0=total_ht, 1=total_vat, 2=total_ttc, 3=pu_ht, 4=pu_vat, 5=pu_ttc, 6=total_ht_without_discount,
 * 7=total_vat_without_discount, 8=total_ttc_without_discount, 9=total_localtax1, 10=total_localtax2,
 * 16=multicurrency_total_ht, 17=multicurrency_total_vat, 18=multicurrency_total_ttc, 19=multicurrency_pu_ht
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks	backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class CalculPriceTotalTest extends CommonClassTest
{
	/**
	 * Return a French seller
	 *
	 * @return Societe
	 */
	private function getSeller()
	{
		global $db;

		$seller = new Societe($db);
		$seller->country_code = 'FR';
		$seller->country_id = 1;

		return $seller;
	}

	/**
	 * Return some entries of an array, to compare only the amounts a test is about
	 *
	 * @param	array<int,mixed>	$result		Array returned by calcul_price_total()
	 * @param	int[]				$keys		Keys to keep
	 * @return	array<int,float>				Values of the kept keys, cast to float
	 */
	private function pick($result, $keys)
	{
		$values = array();
		foreach ($keys as $key) {
			$values[$key] = (float) $result[$key];
		}
		return $values;
	}

	/**
	 * Test a line discount on a price excluding tax
	 *
	 * @return void
	 */
	public function testLineDiscountOnPriceExcludingTax()
	{
		$seller = $this->getSeller();

		// 3 x 19.99 HT, 15% discount, VAT 20%
		// Without discount: HT 59.97, TTC 59.97 * 1.2 = 71.964 -> 71.96, VAT 71.96 - 59.97 = 11.99
		// With discount: HT 59.97 * 0.85 = 50.9745 -> 50.97, TTC 50.9745 * 1.2 = 61.1694 -> 61.17, VAT 61.17 - 50.97 = 10.20
		// Unit price is not discounted: pu_ht 19.99, pu_ttc 23.988, pu_vat 3.998
		$result = calcul_price_total(3, 19.99, 15, 20, 0, 0, 0, 'HT', 0, 0, $seller, array(0, 0, 0, 0));
		$this->assertEquals(
			array(0 => 50.97, 1 => 10.2, 2 => 61.17, 3 => 19.99, 4 => 3.998, 5 => 23.988, 6 => 59.97, 7 => 11.99, 8 => 71.96),
			$this->pick($result, array(0, 1, 2, 3, 4, 5, 6, 7, 8)),
			'3 x 19.99 HT with 15% discount and 20% VAT'
		);

		// 100% discount gives a zero line
		$result = calcul_price_total(2, 45, 100, 20, 0, 0, 0, 'HT', 0, 0, $seller, array(0, 0, 0, 0));
		$this->assertEquals(array(0 => 0.0, 1 => 0.0, 2 => 0.0, 6 => 90.0), $this->pick($result, array(0, 1, 2, 6)), '100% discount');
	}

	/**
	 * Test a price entered including tax
	 *
	 * @return void
	 */
	public function testPriceIncludingTax()
	{
		$seller = $this->getSeller();

		// 3 x 9.99 TTC, VAT 5.5%: TTC 29.97, HT 29.97 / 1.055 = 28.4076 -> 28.41, VAT 29.97 - 28.41 = 1.56
		// pu_ht 9.99 / 1.055 = 9.469194 -> 9.46919, pu_vat 9.99 - 9.46919 = 0.52081
		$result = calcul_price_total(3, 9.99, 0, 5.5, 0, 0, 0, 'TTC', 0, 0, $seller, array(0, 0, 0, 0));
		$this->assertEquals(
			array(0 => 28.41, 1 => 1.56, 2 => 29.97, 3 => 9.46919, 4 => 0.52081, 5 => 9.99),
			$this->pick($result, array(0, 1, 2, 3, 4, 5)),
			'3 x 9.99 TTC with 5.5% VAT'
		);

		// The TTC entered by the user is kept: 1 x 1.00 TTC, VAT 20%: HT 0.8333 -> 0.83, VAT 0.17
		$result = calcul_price_total(1, 1, 0, 20, 0, 0, 0, 'TTC', 0, 0, $seller, array(0, 0, 0, 0));
		$this->assertEquals(array(0 => 0.83, 1 => 0.17, 2 => 1.0), $this->pick($result, array(0, 1, 2)), '1.00 TTC with 20% VAT');
	}

	/**
	 * Test negative lines (credit note lines, discount lines) are the opposite of positive lines
	 *
	 * @return void
	 */
	public function testNegativeLinesAreSymmetric()
	{
		$seller = $this->getSeller();

		// 1 x -10.01 HT, VAT 20%: TTC -12.012 -> -12.01, VAT -2.00
		$result = calcul_price_total(1, -10.01, 0, 20, 0, 0, 0, 'HT', 0, 0, $seller, array(0, 0, 0, 0));
		$this->assertEquals(array(0 => -10.01, 1 => -2.0, 2 => -12.01), $this->pick($result, array(0, 1, 2)), 'Negative unit price');

		// -2 x 5.555 HT, VAT 10%: HT -11.11, TTC -12.221 -> -12.22, VAT -1.11
		$result = calcul_price_total(-2, 5.555, 0, 10, 0, 0, 0, 'HT', 0, 0, $seller, array(0, 0, 0, 0));
		$this->assertEquals(array(0 => -11.11, 1 => -1.11, 2 => -12.22), $this->pick($result, array(0, 1, 2)), 'Negative quantity');

		// A half cent is rounded away from zero, in both directions: 0.125 -> 0.13 and -0.125 -> -0.13
		$resultpos = calcul_price_total(1, 0.125, 0, 0, 0, 0, 0, 'HT', 0, 0, $seller, array(0, 0, 0, 0));
		$resultneg = calcul_price_total(1, -0.125, 0, 0, 0, 0, 0, 'HT', 0, 0, $seller, array(0, 0, 0, 0));
		$this->assertEquals(array(0 => 0.13, 2 => 0.13), $this->pick($resultpos, array(0, 2)), 'Half cent positive');
		$this->assertEquals(array(0 => -0.13, 2 => -0.13), $this->pick($resultneg, array(0, 2)), 'Half cent negative');
	}

	/**
	 * Test the progress parameter used by situation invoices
	 *
	 * @return void
	 */
	public function testProgressOfSituationInvoice()
	{
		$seller = $this->getSeller();

		// 1 x 1000 HT, VAT 20%, progress 30%: HT 300, VAT 60, TTC 360. Unit price is not affected by progress.
		$result = calcul_price_total(1, 1000, 0, 20, 0, 0, 0, 'HT', 0, 0, $seller, array(0, 0, 0, 0), 30);
		$this->assertEquals(array(0 => 300.0, 1 => 60.0, 2 => 360.0, 3 => 1000.0), $this->pick($result, array(0, 1, 2, 3)), 'Progress 30%');

		// Progress and discount are cumulated: 1000 x 30% x (1 - 10%) = 270 HT, VAT 54, TTC 324
		$result = calcul_price_total(1, 1000, 10, 20, 0, 0, 0, 'HT', 0, 0, $seller, array(0, 0, 0, 0), 30);
		$this->assertEquals(array(0 => 270.0, 1 => 54.0, 2 => 324.0), $this->pick($result, array(0, 1, 2)), 'Progress 30% and discount 10%');
	}

	/**
	 * Test amounts in foreign currency
	 *
	 * @return void
	 */
	public function testMulticurrency()
	{
		$seller = $this->getSeller();

		// Unit price given in foreign currency only: 3 x 50.00, rate 1.25, VAT 20%
		// Main currency: pu 50 / 1.25 = 40, HT 120, VAT 24, TTC 144. Foreign currency: HT 150, VAT 30, TTC 180, pu 50
		$result = calcul_price_total(3, 0, 0, 20, 0, 0, 0, 'HT', 0, 0, $seller, array(0, 0, 0, 0), 100, 1.25, 50);
		$this->assertEquals(
			array(0 => 120.0, 1 => 24.0, 2 => 144.0, 3 => 40.0, 16 => 150.0, 17 => 30.0, 18 => 180.0, 19 => 50.0),
			$this->pick($result, array(0, 1, 2, 3, 16, 17, 18, 19)),
			'Price in foreign currency'
		);

		// Rate 1: foreign amounts are a copy of the main amounts
		$result = calcul_price_total(2, 12.5, 0, 20, 0, 0, 0, 'HT', 0, 0, $seller, array(0, 0, 0, 0), 100, 1);
		$this->assertEquals(array(16 => 25.0, 17 => 5.0, 18 => 30.0), $this->pick($result, array(16, 17, 18)), 'Rate 1');
	}

	/**
	 * Test local taxes
	 *
	 * @return void
	 */
	public function testLocalTaxes()
	{
		$seller = $this->getSeller();
		$seller->localtax2_assuj = 1;	// A negative localtax rate given as parameter means "use the setup of the seller"

		// Withholding tax (localtax2 type 1, on amount excl. VAT) of -15%: 1 x 100 HT, VAT 21%
		// localtax2 = 100 x -15% = -15, TTC 100 + 21 - 15 = 106
		$result = calcul_price_total(1, 100, 0, 21, 0, -15, 0, 'HT', 0, 1, $seller, array('0', 0, '1', -15));
		$this->assertEquals(array(0 => 100.0, 1 => 21.0, 2 => 106.0, 9 => 0.0, 10 => -15.0), $this->pick($result, array(0, 1, 2, 9, 10)), 'Withholding tax -15%');

		// Localtax1 type 2 (on amount incl. VAT) of 5.2%: 1 x 100 HT, VAT 21%
		// localtax1 = 121 x 5.2% = 6.292 -> 6.29, TTC 121 + 6.29 = 127.29, VAT stays 21
		$result = calcul_price_total(1, 100, 0, 21, 5.2, 0, 0, 'HT', 0, 0, $seller, array('2', 5.2, '0', 0));
		$this->assertEquals(array(0 => 100.0, 1 => 21.0, 2 => 127.29, 9 => 6.29, 10 => 0.0), $this->pick($result, array(0, 1, 2, 9, 10)), 'Localtax1 5.2% on amount incl. VAT');

		// Localtax1 type 4 applies on products only: no localtax on a service (type 1)
		$result = calcul_price_total(1, 100, 0, 21, 5.2, 0, 0, 'HT', 0, 1, $seller, array('4', 5.2, '0', 0));
		$this->assertEquals(array(2 => 121.0, 9 => 0.0), $this->pick($result, array(2, 9)), 'Localtax1 on products only, line is a service');
	}

	/**
	 * Test options that change the rounding
	 *
	 * @return void
	 */
	public function testRoundingOptions()
	{
		global $conf;

		$seller = $this->getSeller();

		// Discount applied on unit price, rounded, then multiplied by qty: 10 x 1.25 HT, discount 15%
		// Unit discount 0.1875 -> 0.19, unit net 1.06, HT 10.60, TTC 12.72, VAT 2.12
		$conf->global->MAIN_APPLY_DISCOUNT_ON_UNIT_PRICE_THEN_ROUND_BEFORE_MULTIPLICATION_BY_QTY = 'MT';
		try {
			$result = calcul_price_total(10, 1.25, 15, 20, 0, 0, 0, 'HT', 0, 0, $seller, array(0, 0, 0, 0));
			$this->assertEquals(array(0 => 10.6, 1 => 2.12, 2 => 12.72, 6 => 12.5), $this->pick($result, array(0, 1, 2, 6)), 'Discount rounded on unit price');
		} finally {
			$conf->global->MAIN_APPLY_DISCOUNT_ON_UNIT_PRICE_THEN_ROUND_BEFORE_MULTIPLICATION_BY_QTY = '';
		}

		// Totals rounded to 0.05: 1 x 10.03 HT, VAT 8.1%
		// HT 10.03 -> 10.05, VAT (10.03 x 1.081 = 10.84) - 10.03 = 0.81 -> 0.80, TTC 10.05 + 0.80 = 10.85
		$conf->global->MAIN_ROUNDING_RULE_TOT = '0.05';
		try {
			$result = calcul_price_total(1, 10.03, 0, 8.1, 0, 0, 0, 'HT', 0, 0, $seller, array(0, 0, 0, 0));
			$this->assertEquals(array(0 => 10.05, 1 => 0.8, 2 => 10.85), $this->pick($result, array(0, 1, 2)), 'Totals rounded to 0.05');
		} finally {
			$conf->global->MAIN_ROUNDING_RULE_TOT = '';
		}
	}
}
