CREATE TABLE IF NOT EXISTS `tbl_solar_expenses` (
  `Id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `expenses` varchar(255) NOT NULL,
  `services` varchar(255) NOT NULL,
  `amount` text NOT NULL,
  `date` date NOT NULL,
  `payment_gateway` varchar(255) NOT NULL,
  UNIQUE KEY `Id` (`Id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
