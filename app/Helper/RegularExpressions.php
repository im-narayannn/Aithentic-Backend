<?php

/**
 * Regex Constants for Validation
 *
 * This file contains various regular expression constants used for validating
 * mobile numbers, country codes, IP addresses, MAC addresses, and other patterns.
 * @package ValidationRegexConstants
 * @author  [VISHWAJEET MALLAN]
 * @version 1.0
 */

const MOBILE_REGEX = '/^[0-9]{10,14}$/';
const COUNTRY_CODE_REGEX = '/^\+[0-9]{1,5}$/';
const IPV4_REGEX = '/^' .
    '((25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)\.){3}' .
    '(25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)' .
    '(\/\d{1,2})?' .
    '$/';
const IPV6_REGEX = '/^(?:[0-9a-fA-F]{1,4}:){7}[0-9a-fA-F]{1,4}|' .
    '(?:[0-9a-fA-F]{1,4}:){1,6}:(?:[0-9a-fA-F]{1,4}:){0,5}[0-9a-fA-F]{1,4}|' .
    '(?:[0-9a-fA-F]{1,4}:){1,5}:(?:[0-9a-fA-F]{1,4}:){0,4}[0-9a-fA-F]{1,4}|' .
    '(?:[0-9a-fA-F]{1,4}:){1,4}:(?:[0-9a-fA-F]{1,4}:){0,3}[0-9a-fA-F]{1,4}|' .
    '(?:[0-9a-fA-F]{1,4}:){1,3}:(?:[0-9a-fA-F]{1,4}:){0,2}[0-9a-fA-F]{1,4}|' .
    '(?:[0-9a-fA-F]{1,4}:){1,2}:(?:[0-9a-fA-F]{1,4}:){0,1}[0-9a-fA-F]{1,4}|' .
    '(?:[0-9a-fA-F]{1,4}:):[0-9a-fA-F]{1,4}:(?:[0-9a-fA-F]{1,4}:){0,1}[0-9a-fA-F]{1,4}|' .
    '(?:[0-9a-fA-F]{1,4}:):(?:[0-9a-fA-F]{1,4}:){0,2}[0-9a-fA-F]{1,4}|' .
    '(?:[0-9a-fA-F]{1,4}:):(?:[0-9a-fA-F]{1,4}:){0,3}[0-9a-fA-F]{1,4}|' .
    '(?:[0-9a-fA-F]{1,4}:):(?:[0-9a-fA-F]{1,4}:){0,4}[0-9a-fA-F]{1,4}|' .
    '(?:[0-9a-fA-F]{1,4}:):(?:[0-9a-fA-F]{1,4}:){0,5}[0-9a-fA-F]{1,4}|' .
    '(?:[0-9a-fA-F]{1,4}:):(?:[0-9a-fA-F]{1,4}:){0,6}[0-9a-fA-F]{1,4}|' .
    '::(?:[0-9a-fA-F]{1,4}:){0,5}[0-9a-fA-F]{1,4}|' .
    '(?:[0-9a-fA-F]{1,4}:){1,6}::$/';
const ALPHANUMERIC_REGEX ='/^[a-zA-Z0-9 ]+$/';
const COMPANY_NAME_REGEX = '/[^A-Za-z0-9\-]/';
const TEXT_IN_PARENTHESES_PATTERN = '/\([^)]*\)/';
const SPECIAL_CHARACTERS_REGEX = '/[^\w\s]+/';
const SPACES_REGEX = '/\s+/';
const MAC_ADDRESS_SAME_OCTETS_REGEX = '^([0-9a-fA-F]{2}):\\1:\\1:\\1:\\1:\\1$';
const MAC_ADDRESS_REGEX = '^([0-9a-fA-F]{2}:){5}[0-9a-fA-F]{2}$';
const REGISTER_EMAIL_REGEX = '/^[A-Za-z0-9._%+-]+@[A-Za-z0-9&]+(?:\.[A-Za-z0-9&]+)+$/';
const DOMAIN_REGEX = '/^(https?:\/\/)?([\da-zA-Z&\.-]+)\.([a-zA-Z\.]{2,6})([\/\w \.-]*)*\/?$/';
const IPSUBNET_REGEX = '/^' .
    '((25[0-5]|2[0-4][0-9]|[01]?[0-9]{1,2})\.){3}' .
    '(25[0-5]|2[0-4][0-9]|[01]?[0-9]{1,2})\/' .
    '(3[0-2]|[1-2]?[0-9])$/';

