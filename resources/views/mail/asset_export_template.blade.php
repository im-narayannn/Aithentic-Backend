<?php
/**
 * Email Template
 *
 * This file is part of the [Aithentic] project.
 *
 * @copyright (c) 2023 Aithentic Team
 * @license MIT (https://opensource.org/licenses/MIT)
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="shortcut icon" type="image/png" sizes="114x114" href="/images/favicon/apple-icon-114x114.png">
    <title>Email Template</title>
</head>
<body>
    @include('mail.commons.header')
    {!! str_replace(['@awsurl@', '@URL@', '@logo@'], [$url, config('app.app_front_url'), $logo], $body) !!}
    @include('mail.commons.footer')
</body>
</html>
