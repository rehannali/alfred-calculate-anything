<?php

/**
 * Test cases
 *
 * query   what the user types (after the keyword for keyword actions)
 * action  vat, time or color for keyword based actions
 * env     workflow settings for this case
 * expect  exact item titles, by position
 * match   regex for item titles, by position
 * cmd     exact "copy without format" (cmd) argument, by position
 * none    true when no result is expected
 * php     extra php arguments, e.g. to disable a function
 *
 * Fixture rates: 1 EUR = 1.1 USD = 0.85 GBP = 310 PKR = 64 PHP
 * Crypto: BTC 90000 USD, ETH 3000 USD, PEPE 0.00001 USD
 */

return [
    // Currency
    ['query' => '100 usd', 'expect' => ['100 USD']],
    ['query' => '100 usd', 'env' => ['base_currencies' => 'PKR'], 'expect' => ['28,181.81 PKR']],
    ['query' => '100 euros to dollars', 'expect' => ['110 USD']],
    ['query' => '100 dollars to euros', 'expect' => ['90.90 EUR']],
    ['query' => '100€ to £', 'expect' => ['85 GBP']],
    ['query' => '100eur', 'env' => ['base_currencies' => 'USD, PKR'], 'expect' => ['110 USD', '31,000 PKR']],
    ['query' => '26000php', 'expect' => ['446.87 USD']],
    ['query' => '1000.5 usd', 'expect' => ['1,000.5 USD']],
    ['query' => '0 usd', 'expect' => ['0 USD']],
    ['query' => '100 usd to jpy', 'expect' => ['Exchange rate not available for JPY']],
    ['query' => '100 usd to pkr', 'php' => ['-d', 'disable_functions=curl_init'], 'env' => ['fixtures' => 'none'], 'expect' => ['The PHP curl extension is not installed']],

    // Cryptocurrency
    ['query' => '1 btc to usd', 'expect' => ['90,000 USD']],
    ['query' => '1 btc to pkr', 'expect' => ['25,363,636.36 PKR'], 'count' => 1],
    ['query' => '1 btc', 'env' => ['base_currencies' => 'USD,EUR'], 'expect' => ['90,000 USD', '81,818.18 EUR']],
    ['query' => '1 eth to btc', 'expect' => ['0.03 BTC']],
    ['query' => '1 btc to btc', 'expect' => ['1 BTC']],
    ['query' => '0 btc to usd', 'expect' => ['0 USD']],
    ['query' => '90000 usd to btc', 'expect' => ['1 BTC']],
    ['query' => '99000 eur to btc', 'expect' => ['1.21 BTC']],
    ['query' => '1000000 pepe to usd', 'env' => ['custom_cryptocurrencies' => 'PEPE'], 'expect' => ['10 USD']],
    ['query' => '1 pepe to usd', 'env' => ['custom_cryptocurrencies' => 'PEPE'], 'expect' => ['0.00001 USD']],

    // Units
    ['query' => '100km to m', 'expect' => ['100,000 m']],
    ['query' => '1 mile to km', 'expect' => ['1.609344 km']],
    ['query' => '100c to f', 'expect' => ['212 f']],
    ['query' => '32f to c', 'expect' => ['0 c']],
    ['query' => '1 lb to oz', 'expect' => ['16 oz']],
    ['query' => '100 g to oz', 'expect' => ['3.5273962 oz']],
    ['query' => '1 day to hours', 'expect' => ['24 hours']],
    ['query' => '0 km to m', 'expect' => ['0 m']],
    ['query' => '4500 ft2 to m2', 'expect' => ['418.06368 m2']],
    ['query' => '1 ha to m2', 'expect' => ['10,000 m2']],
    ['query' => '2 acres in hectares', 'expect' => ['0.80937128 ha']],
    ['query' => '1000 sqft to sqm', 'expect' => ['92.90304 m2']],
    ['query' => '84 in ft', 'expect' => ['7 ft']],
    ['query' => '90 in ft', 'expect' => ['7.5 ft', '7 ft, 6 in']],
    ['query' => '100 in ft', 'expect' => ['8.33333333 ft', '8 ft, 4 in']],
    ['query' => '8 ukpt to ukgal', 'expect' => ['1 ukgal']],
    ['query' => '1 ukgal to ukpt', 'expect' => ['8 ukpt']],
    ['query' => '2 uk pints to ml', 'expect' => ['1,136.5225 ml']],
    ['query' => '100 ml to oz', 'expect' => ['3.38140227 floz']],
    ['query' => '1 cup to oz', 'expect' => ['8 floz']],
    ['query' => '2 cups to tablespoons', 'expect' => ['32 tbsp']],
    ['query' => '1 tbsp to tsp', 'expect' => ['3 tsp']],
    ['query' => '2 tazas a ml', 'env' => ['language' => 'es_ES'], 'expect' => ['473.176473 ml']],
    ['query' => '1 hektar till kvm', 'env' => ['language' => 'sv_SE'], 'expect' => ['10,000 m2']],

    // Data storage and px, em, rem
    ['query' => '2gb to mb', 'expect' => ['2,000 MB']],
    ['query' => '1tb gb', 'expect' => ['1,000 GB']],
    ['query' => '1 gib to mb', 'expect' => ['1,073.741824 MB']],
    ['query' => '12px to em', 'expect' => ['0.75em']],
    ['query' => '16px', 'expect' => ['1em', '1rem', '12pt']],

    // Percentages
    ['query' => '100 + 16%', 'expect' => ['116']],
    ['query' => '116 - 16%', 'expect' => ['97.44']],
    ['query' => '100 - 100%', 'expect' => ['0']],
    ['query' => '16% of 200', 'expect' => ['32']],
    ['query' => '1,000 + 10%', 'expect' => ['1,100']],
    ['query' => '30 % 40', 'match' => ['/^30 is 75% of 40$/']],
    ['query' => '10,5+5%', 'env' => ['decimal_separator' => 'comma', 'number_output_format' => 'dot_comma'], 'expect' => ['11,025']],
    ['query' => '30,5% of 100', 'env' => ['decimal_separator' => 'comma', 'number_output_format' => 'dot_comma'], 'expect' => ['30,5']],
    ['query' => '1000.5 + 10%', 'env' => ['number_output_format' => 'dot_comma'], 'expect' => ['1.100,55']],

    // Copy without format follows the output format
    ['query' => '1000.5 + 10%', 'env' => ['number_output_format' => 'dot_comma'], 'cmd' => ['1100.55']],
    ['query' => '1000 km to m', 'env' => ['number_output_format' => 'dot_comma'], 'expect' => ['1.000.000 m'], 'cmd' => ['1000000']],
    ['query' => '1000 eur', 'env' => ['number_output_format' => 'space_comma'], 'expect' => ['1 100 USD'], 'cmd' => ['1100']],

    // VAT
    ['action' => 'vat', 'query' => '1000.50', 'expect' => ['VAT of 1,000.5 = 160.08', '1,000.5 plus VAT = 1,160.58', '1,000.5 minus VAT = 862.5']],
    ['action' => 'vat', 'query' => '99.99', 'expect' => ['VAT of 99.99 = 16', '99.99 plus VAT = 115.99', '99.99 minus VAT = 86.2']],
    ['action' => 'vat', 'query' => '1000,50', 'env' => ['decimal_separator' => 'comma', 'number_output_format' => 'dot_comma'], 'expect' => ['VAT of 1.000,5 = 160,08']],
    ['query' => '1000.50 + vat', 'expect' => ['1,160.58']],
    ['query' => '1160.58 - vat', 'expect' => ['1,000.5']],

    // Time
    ['action' => 'time', 'query' => '1577836800', 'expect' => ['1 January, 2020']],
    ['action' => 'time', 'query' => '1577836800', 'env' => ['date_format_preset' => 'l, j F Y, g:i a', 'date_format' => ''], 'expect' => ['Wednesday, 1 January 2020, 12:00 am']],
    ['action' => 'time', 'query' => '1577836800', 'env' => ['date_format_preset' => 'D, j M Y, H:i', 'date_format' => 'Y'], 'expect' => ['Wed, 1 Jan 2020, 00:00']],
    ['action' => 'time', 'query' => '1577836800', 'env' => ['date_format_preset' => 'Y-m-d H:i:s'], 'expect' => ['2020-01-01 00:00:00']],
    ['action' => 'time', 'query' => '1577836800', 'env' => ['date_format_preset' => 'custom', 'date_format' => 'j \\d\\e F \\d\\e Y'], 'expect' => ['1 de January de 2020']],
    ['action' => 'time', 'query' => '1577836800', 'env' => ['date_format_preset' => 'custom', 'date_format' => 'l j F Y | Y-m-d'], 'expect' => ['Wednesday 1 January 2020', '2020-01-01']],
    ['action' => 'time', 'query' => '1577836800', 'env' => ['date_format_preset' => 'custom', 'date_format' => ''], 'expect' => ['Wednesday, 1 January 2020, 12:00 am']],
    ['action' => 'time', 'query' => '1577836800', 'env' => ['date_format' => ''], 'expect' => ['Wednesday, 1 January 2020, 12:00 am']],
    ['action' => 'time', 'query' => '1577836800', 'env' => ['language' => 'es_ES', 'date_format_preset' => 'l, j F Y, g:i a'], 'expect' => ['miércoles, 1 enero 2020, 12:00 a. m.']],
    ['action' => 'time', 'query' => '1577836800123', 'env' => ['date_format' => 'Y-m-d H:i:s.v'], 'expect' => ['2020-01-01 00:00:00.123', 2 => '1577836800', 3 => '1577836800123']],
    ['action' => 'time', 'query' => '1577836800123456', 'env' => ['date_format' => 'Y-m-d H:i:s.v'], 'expect' => ['2020-01-01 00:00:00.123']],
    ['action' => 'time', 'query' => '1577836800123456789', 'env' => ['date_format' => 'Y-m-d H:i:s.v'], 'expect' => ['2020-01-01 00:00:00.123']],
    ['action' => 'time', 'query' => '1577836800.5', 'env' => ['date_format' => 'Y-m-d H:i:s.v'], 'expect' => ['2020-01-01 00:00:00.500']],
    ['action' => 'time', 'query' => '1577836800', 'expect' => [2 => '1577836800', 3 => '1577836800000']],
    ['action' => 'time', 'query' => '0', 'env' => ['date_format' => 'Y-m-d H:i:s'], 'expect' => ['1970-01-01 00:00:00']],
    ['action' => 'time', 'query' => '-86400', 'env' => ['date_format' => 'Y-m-d'], 'expect' => ['1969-12-31']],
    ['action' => 'time', 'query' => '1577836800000 utc to tokyo', 'env' => ['date_format' => 'Y-m-d H:i T'], 'expect' => ['2020-01-01 09:00 JST']],
    ['action' => 'time', 'query' => '+15 days', 'match' => [1 => '/^2 weeks, 1 day$/']],
    ['action' => 'time', 'query' => 'now plus 3 days', 'match' => [1 => '/^3 days$/']],
    ['action' => 'time', 'query' => 'days until 31 december', 'match' => ['/^\d+ days?$/']],
    ['action' => 'time', 'query' => 'until 31 december', 'match' => ['/^\d+ days?$/']],
    ['action' => 'time', 'query' => 'minute until 31 december', 'match' => ['/^\d+ minutes?$/']],
    ['action' => 'time', 'query' => 'start of 2021', 'expect' => ['1 January, 2021']],
    ['action' => 'time', 'query' => 'end of 2021', 'expect' => ['31 December, 2021']],
    ['action' => 'time', 'query' => '31 December, 2021 18:00:00', 'env' => ['date_format' => 'j F, Y, G:i'], 'expect' => ['31 December, 2021, 18:00']],
    ['action' => 'time', 'query' => '31/12/2021 18:00:00', 'env' => ['date_format' => 'j F, Y, G:i'], 'expect' => ['31 December, 2021, 18:00']],
    ['action' => 'time', 'query' => '12/31/2021', 'expect' => ['31 December, 2021']],
    ['action' => 'time', 'query' => '25 December, 2021 - 31 December, 2021', 'expect' => ['6 days']],
    ['action' => 'time', 'query' => 'garbage text', 'expect' => ['...']],
    ['action' => 'time', 'query' => '1577836800', 'env' => ['timezone' => 'Asia/Karachi', 'date_format' => 'G:i'], 'expect' => ['5:00']],
    ['action' => 'time', 'query' => 'dias hasta 31 diciembre', 'env' => ['language' => 'es_ES'], 'match' => ['/^\d+ días?$/']],
    ['action' => 'time', 'query' => '+30 días', 'env' => ['language' => 'es_ES'], 'match' => [1 => '/^4 semanas, 2 días$/']],
    ['action' => 'time', 'query' => 'inicio de 2020', 'env' => ['language' => 'es_ES'], 'expect' => ['1 enero, 2020']],
    ['action' => 'time', 'query' => '+3 dagar', 'env' => ['language' => 'sv_SE'], 'match' => [1 => '/^3 dagar$/']],
    ['action' => 'time', 'query' => 'dagar till 31 december', 'env' => ['language' => 'sv_SE'], 'match' => ['/^\d+ dagar?$/']],

    // Color
    ['action' => 'color', 'query' => '#ff0000 rgb', 'expect' => ['rgb(255, 0, 0)']],
    ['action' => 'color', 'query' => 'rgb(255, 0, 0) to hex', 'expect' => ['#ff0000']],
    ['action' => 'color', 'query' => 'rgb(51,102,153) hex', 'expect' => ['#336699']],
    ['action' => 'color', 'query' => 'rgba(255,0,0,0.5) hex', 'expect' => ['#ff000080']],
    ['action' => 'color', 'query' => '#ff000080 rgb', 'expect' => ['rgba(255, 0, 0, 0.5)']],
    ['action' => 'color', 'query' => 'hsl(120,100%,25%) hex', 'expect' => ['#008000']],
    ['action' => 'color', 'query' => 'hsl(210 50% 40% / 50%) hex', 'expect' => ['#33669980']],
    ['action' => 'color', 'query' => '336699 hsl', 'expect' => ['hsl(210, 50%, 40%)']],
    ['action' => 'color', 'query' => 'rebeccapurple hex', 'expect' => ['#663399']],
    ['action' => 'color', 'query' => '#336699 cmyk', 'expect' => ['cmyk(67%, 33%, 0%, 40%)']],
    ['action' => 'color', 'query' => '#336699', 'expect' => ['#336699', 'rgb(51, 102, 153)', 'hsl(210, 50%, 40%)', 'hsv(210, 67%, 60%)', 'hwb(210, 20%, 40%)', 'cmyk(67%, 33%, 0%, 40%)', 'lab(42.01% -0.14 -32.85)']],
    ['action' => 'color', 'query' => '#zzzzzz rgb', 'expect' => ['...']],
    ['action' => 'color', 'query' => '#336699 a rgb', 'env' => ['language' => 'es_ES'], 'expect' => ['rgb(51, 102, 153)']],

    // Number bases
    ['query' => '255 to hex', 'expect' => ['0xff'], 'cmd' => ['ff']],
    ['query' => '255 in binary', 'expect' => ['0b11111111']],
    ['query' => '255 hex', 'expect' => ['0xff']],
    ['query' => '0xff', 'expect' => ['255', '0o377', '0b11111111']],
    ['query' => '0xff to dec', 'expect' => ['255']],
    ['query' => '0b1010 to decimal', 'expect' => ['10']],
    ['query' => '0o17 as hex', 'expect' => ['0xf']],
    ['query' => '0xffffffffffffffffff', 'expect' => ['The number is too large']],
    ['query' => '255 a hex', 'env' => ['language' => 'es_ES'], 'expect' => ['0xff']],

    // Number scales and Indian numbering
    ['query' => '2.5 crore', 'expect' => ['25,000,000', '25 million', '250 lakh']],
    ['query' => '15 lakh to million', 'expect' => ['1.5 million']],
    ['query' => '1500000 in lakh', 'expect' => ['15 lakh']],
    ['query' => '3 billion to crore', 'expect' => ['300 crore']],
    ['query' => '1,00,000 to lakh', 'expect' => ['1 lakh']],
    ['query' => '15 lakh a millones', 'env' => ['language' => 'es_ES'], 'expect' => ['1.5 millones']],
    ['query' => '12345678.9 km to m', 'env' => ['number_output_format' => 'indian'], 'expect' => ['12,34,56,78,900 m'], 'cmd' => ['12345678900']],
    ['query' => '1234567 + 10%', 'env' => ['number_output_format' => 'indian'], 'expect' => ['13,58,023.7']],
    ['query' => '1234567', 'env' => ['number_output_format' => 'indian'], 'expect' => ['12,34,567', '1,234,567', '12.34567 lakh', '1.234567 million'], 'cmd' => ['1234567', '1234567']],
    ['query' => '1,234,567', 'env' => ['number_output_format' => 'indian'], 'expect' => ['12,34,567', '1,234,567']],
    ['query' => '12,34,567', 'expect' => ['12,34,567', '1,234,567']],
    ['query' => '1000000000', 'env' => ['number_output_format' => 'indian'], 'expect' => ['1,00,00,00,000', '1,000,000,000', '100 crore', '1 billion']],
    ['query' => '1234567', 'env' => ['number_output_format' => 'indian', 'decimal_separator' => 'comma'], 'expect' => ['12,34,567']],
    ['query' => '99999', 'env' => ['number_output_format' => 'indian'], 'none' => true],
    ['query' => '1234567', 'none' => true],
    ['query' => '1000 usd to pkr', 'env' => ['number_output_format' => 'indian'], 'expect' => ['2,81,818.18 PKR'], 'cmd' => ['281818.18']],
    ['query' => '100 usd to pkr', 'env' => ['number_output_format' => 'indian'], 'expect' => ['28,181.81 PKR']],
    ['query' => '1 btc', 'env' => ['number_output_format' => 'indian', 'base_currencies' => 'PKR'], 'expect' => ['2,53,63,636.36 PKR']],
    ['action' => 'vat', 'query' => '1234567', 'env' => ['number_output_format' => 'indian'], 'expect' => ['VAT of 12,34,567 = 1,97,530.72']],
    ['query' => '50 gb to kb', 'env' => ['number_output_format' => 'indian'], 'expect' => ['5,00,00,000 kB']],
    ['query' => '999999999999999 km to m', 'env' => ['number_output_format' => 'indian'], 'expect' => ['9,99,99,99,99,99,99,99,000 m']],

    // Amount suffixes and scientific notation
    ['query' => '10M EUR in USD', 'expect' => ['11,000,000 USD']],
    ['query' => '2.5k usd to eur', 'expect' => ['2,272.72 EUR']],
    ['query' => '1 lakh pkr to usd', 'expect' => ['354.83 USD']],
    ['query' => '1k btc to usd', 'expect' => ['90,000,000 USD']],
    ['query' => '10m to cm', 'expect' => ['1,000 cm']],
    ['query' => '10k to c', 'expect' => ['-263.1 c']],
    ['query' => '1e-5m to cm', 'expect' => ['0.001 cm']],
    ['query' => '1e3 km to m', 'expect' => ['1,000,000 m']],
    ['query' => '1.5e3 usd to eur', 'expect' => ['1,363.63 EUR']],
    ['query' => '1eth to btc', 'expect' => ['0.03 BTC']],

    // Imperial units
    ['query' => '8 furlongs to mi', 'expect' => ['1 mi']],
    ['query' => '1 league to mi', 'expect' => ['3 mi']],
    ['query' => '10 chains to furlong', 'expect' => ['1 furlong']],
    ['query' => '1 fathom to ft', 'expect' => ['6 ft']],
    ['query' => '1000 thou to in', 'expect' => ['1 in']],
    ['query' => '1 hand to in', 'expect' => ['4 in']],
    ['query' => '1 rood to perches', 'expect' => ['40 perch']],
    ['query' => '9 sq ft to sq yd', 'expect' => ['1 yd2']],
    ['query' => '4 gills to ukpt', 'expect' => ['1 ukpt']],
    ['query' => '1 barrel to gal', 'expect' => ['42 gal']],
    ['query' => '7000 grains to lb', 'expect' => ['1 lb']],
    ['query' => '1 cwt to lb', 'expect' => ['112 lb']],
    ['query' => '1 us hundredweight to lb', 'expect' => ['100 lb']],

    // Timezone conversion, dated so daylight saving is deterministic
    ['action' => 'time', 'query' => '1 july 2026 15:00 pst to cet', 'env' => ['date_format' => 'j M G:i T'], 'expect' => ['2 Jul 0:00 CEST']],
    ['action' => 'time', 'query' => '1 january 2026 15:00 pst to cet', 'env' => ['date_format' => 'j M G:i T'], 'expect' => ['2 Jan 0:00 CET']],
    ['action' => 'time', 'query' => '1 january 2026 3pm pst', 'env' => ['timezone' => 'Asia/Karachi', 'date_format' => 'j M G:i'], 'expect' => ['2 Jan 4:00']],
    ['action' => 'time', 'query' => '1 january 2026 15.30 utc to tokyo', 'env' => ['date_format' => 'j M G:i'], 'expect' => ['2 Jan 0:30']],
    ['action' => 'time', 'query' => '15 pst', 'env' => ['date_format' => 'G:i T'], 'match' => ['/^(22|23):00 UTC$/']],
    ['action' => 'time', 'query' => '1 january 2026 9am new york to london', 'env' => ['date_format' => 'G:i T'], 'expect' => ['14:00 GMT']],
    ['action' => 'time', 'query' => '1 january 2026 5pm utc+5:30', 'env' => ['date_format' => 'G:i'], 'expect' => ['11:30']],
    ['action' => 'time', 'query' => '1577836800 utc', 'env' => ['timezone' => 'Asia/Karachi', 'date_format' => 'G:i'], 'expect' => ['5:00']],
    ['action' => 'time', 'query' => 'now in tokyo', 'env' => ['date_format' => 'T'], 'expect' => ['JST']],
    ['action' => 'time', 'query' => 'utc', 'env' => ['timezone' => 'Asia/Karachi', 'date_format' => 'T'], 'expect' => ['UTC']],
    ['action' => 'time', 'query' => '1 january 2026 15:00 pst a cet', 'env' => ['language' => 'es_ES', 'date_format' => 'G:i T'], 'expect' => ['0:00 CET']],
    ['action' => 'time', 'query' => 'ahora en tokyo', 'env' => ['language' => 'es_ES', 'date_format' => 'T'], 'expect' => ['JST']],

    // Dutch
    ['query' => '100 euro naar dollar', 'env' => ['language' => 'nl_NL'], 'expect' => ['110 USD']],
    ['query' => '2 kopjes naar ml', 'env' => ['language' => 'nl_NL'], 'expect' => ['473.176473 ml']],
    ['query' => '255 naar hex', 'env' => ['language' => 'nl_NL'], 'expect' => ['0xff']],
    ['query' => '100 usd naar jpy', 'env' => ['language' => 'nl_NL'], 'expect' => ['Wisselkoers niet beschikbaar voor JPY']],
    ['action' => 'vat', 'query' => '100', 'env' => ['language' => 'nl_NL', 'vat_value' => '21'], 'expect' => ['BTW van 100 = 21']],
    ['action' => 'time', 'query' => '+3 dagen', 'env' => ['language' => 'nl_NL'], 'match' => [1 => '/^3 dagen$/']],
    ['action' => 'time', 'query' => 'nu in tokyo', 'env' => ['language' => 'nl_NL', 'date_format' => 'T'], 'expect' => ['JST']],
    ['action' => 'color', 'query' => '#336699 naar rgb', 'env' => ['language' => 'nl_NL'], 'expect' => ['rgb(51, 102, 153)']],

    // Number formatting edge cases
    ['query' => '0 + 10%', 'expect' => ['0']],
    ['query' => '999999999999999 km to m', 'expect' => ['999,999,999,999,999,000 m']],
    ['query' => '3e25 m to km', 'expect' => ['30,000,000,000,000,000,000,000 km']],
    ['query' => '1.005 + 0%', 'expect' => ['1.005']],

    // Updates
    ['query' => '100 usd', 'update' => '99.0.0', 'expect' => ['100 USD', 'A new update of this workflow is available: 99.0.0'], 'count' => 2],
    ['query' => '100 usd', 'update' => '4.2.0', 'expect' => ['100 USD'], 'count' => 1],
    ['query' => '100 usd', 'update' => '99.0.0', 'env' => ['check_updates' => '0'], 'count' => 1],
    ['query' => '100 usd', 'update' => '99.0.0', 'env' => ['language' => 'es_ES'], 'expect' => [1 => 'Hay una actualización disponible: 99.0.0']],
    ['query' => 'hello world', 'update' => '99.0.0', 'none' => true],
];
