<?php

if (!defined('IN_SCRIPT')) {
    die('This script should not be manually executed ... Possible Hacking attempt');
}

// MySQL Layer from phpBB2 - original sources available at http://sf.net
// Id: mysql.php,v 1.2 2003/03/17 23:05:17 psotfx Exp
if (!defined('SQL_LAYER'))
{

define('SQL_LAYER', 'mysqli');

#[AllowDynamicProperties]
class sql_db
{
    public $db_connect_id;
    public $query_result;
    public $return_on_error = false;
    public $transaction = false;
    public $sql_report = '';
    public $sql_time = 0;
    public $convertToUtf8 = false;

    //
    // Constructor
    //
    function __construct($sqlserver, $sqluser, $sqlpassword, $database, $port = false, $persistency = false, $DebugSQL=false, $bequiet=false)
    {
        $this->open_queries = array();
        $this->ErrorArray = array('message' => '', 'code' => 0);
        $this->num_queries = 0;
        $this->sql_list = '';
        $this->DebugSQL = $DebugSQL;

        $this->persistency = $persistency;
        $this->user = $sqluser;
        $this->password = $sqlpassword;
        $this->server = $sqlserver . (($port) ? ':' . $port : '');
        $this->dbname = $database;

        try {
            $this->db_connect_id = ($this->persistency) ? mysqli_pconnect($this->server, $this->user, $this->password) : mysqli_connect($this->server, $this->user, $this->password);
        } catch (mysqli_sql_exception $e) {
            $this->ErrorArray['message'] =  $e->getMessage();
            $this->ErrorArray['code'] =  $e->getCode();
            return;
        }

        if (!$this->db_connect_id || mysqli_connect_errno()) {
            $this->ErrorArray['message'] =  mysqli_connect_error();
            $this->ErrorArray['code'] =  mysqli_connect_errno();
            return;
        }

        if ($this->dbname != '')
        {
            try {
                $this->db_connect_id->set_charset("utf8mb4");
                if (mysqli_select_db($this->db_connect_id, $this->dbname))
                {
                    return $this->db_connect_id;
                }
            } catch (mysqli_sql_exception $e) {
                $this->ErrorArray['message'] = $e->getMessage();
                $this->ErrorArray['code'] = $e->getCode();
                return;
            }
        }

        if ($bequiet) {
            $this->ErrorArray['message'] =  mysqli_error($this->db_connect_id);
            $this->ErrorArray['code'] =  mysqli_errno($this->db_connect_id);
            return;
        }
        $this->sql_error('');
    }

    function GetErrorState() {
        return($this->ErrorArray);
    }

    //
    // Other base methods
    //
    function sql_close()
    {
        if (!$this->db_connect_id)
        {
            return false;
        }

        if (count($this->open_queries))
        {
            foreach ($this->open_queries as $query_id)
            {
                if ($query_id instanceof mysqli_result)
                {
                    mysqli_free_result($query_id);
                }
            }
        }

        return mysqli_close($this->db_connect_id);
    }

    function sql_return_on_error($fail = false)
    {
        $this->return_on_error = $fail;
    }

    function sql_ret_queries()
    {
        return $this->sql_list;
    }

    function sql_num_queries()
    {
        return $this->num_queries;
    }

    function sql_transaction($status = 'begin')
    {
        switch ($status)
        {
            case 'begin':
                $this->transaction = true;
                try {
                    $result = mysqli_query($this->db_connect_id, 'BEGIN');
                } catch (mysqli_sql_exception $e) {
                    $result = false;
                }
                break;

            case 'commit':
                $this->transaction = false;
                try {
                    $result = mysqli_query($this->db_connect_id, 'COMMIT');
                } catch (mysqli_sql_exception $e) {
                    $result = false;
                }
                break;

            case 'rollback':
                $this->transaction = false;
                try {
                    $result = mysqli_query($this->db_connect_id, 'ROLLBACK');
                } catch (mysqli_sql_exception $e) {
                    $result = false;
                }
                break;

            default:
                $result = true;
        }

        return $result;
    }

    // Base query method
    function sql_query($query = '', $expire_time = 0, $quiet = false)
    {
        // print $query; return true;
        if ($query != '')
        {
            global $cache;

            if (!$expire_time || !$cache->sql_load($query, $expire_time))
            {
                if ($expire_time)
                {
                    $cache_result = true;
                }

                $this->query_result = false;
                $this->num_queries++;
                if ($this->DebugSQL)
                    $this->sql_list .= "\n\t$query";

                if (!empty($_GET['explain']) && !empty($GLOBALS['IsPrivate']))
                {
                    global $starttime;

                    $curtime = explode(' ', microtime());
                    $curtime = $curtime[0] + $curtime[1] - $starttime;
                }

                try {
                    $this->query_result = mysqli_query($this->db_connect_id, $query); // NOSONAR - query executor; callers are responsible for escaping
                } catch (mysqli_sql_exception $e) {
                    $this->query_result = false;
                }
                if (!$this->query_result)
                {
                    if (!$quiet) {
                        $this->sql_error($query);
                        return false;
                    }
                }

                if (!empty($_GET['explain']) && !empty($GLOBALS['IsPrivate']))
                {
                    $endtime = explode(' ', microtime());
                    $endtime = $endtime[0] + $endtime[1] - $starttime;

                    $this->sql_report .= "<pre>Query:\t" . htmlspecialchars(preg_replace('/[\s]*[\n\r\t]+[\n\r\s\t]*/', "\n\t", $query), ENT_COMPAT, 'UTF-8') . "\n\n";

                    if ($this->query_result)
                    {
                        $this->sql_report .= "Time before:  " . htmlspecialchars($curtime, ENT_COMPAT, 'UTF-8') . "\nTime after:   " . htmlspecialchars($endtime, ENT_COMPAT, 'UTF-8') . "\nElapsed time: <b>" . htmlspecialchars($endtime - $curtime, ENT_COMPAT, 'UTF-8') . "</b>\n</pre>";
                    }
                    else
                    {
                        $error = $this->sql_error();
                        $this->sql_report .= '<b>FAILED</b> - MySQL Error ' . htmlspecialchars($error['code'], ENT_COMPAT, 'UTF-8') . ': ' . htmlspecialchars($error['message'], ENT_COMPAT, 'UTF-8') . '<br><br><pre>';
                    }

                    $this->sql_time += $endtime - $curtime;

                    if (preg_match('/^SELECT/', $query))
                    {
                        $html_table = FALSE;
                        try {
                            $result = mysqli_query($this->db_connect_id, "EXPLAIN $query"); // NOSONAR - explain mode is restricted to SELECT queries
                        } catch (mysqli_sql_exception $e) {
                            $result = false;
                        }
                        if ($result)
                        {
                            while ($row = mysqli_fetch_assoc($result))
                            {
                                if (!$html_table && count($row))
                                {
                                    $html_table = TRUE;
                                    $this->sql_report .= "<table width=100% border=1 cellpadding=2 cellspacing=1>\n";
                                    $this->sql_report .= "<tr>\n<td><b>" . implode("</b></td>\n<td><b>", array_map(function($v) { return htmlspecialchars($v, ENT_COMPAT, 'UTF-8'); }, array_keys($row))) . "</b></td>\n</tr>\n";
                                }
                                $this->sql_report .= "<tr>\n<td>" . implode("&nbsp;</td>\n<td>", array_map(function($v) { return htmlspecialchars($v ?? '', ENT_COMPAT, 'UTF-8'); }, array_values($row))) . "&nbsp;</td>\n</tr>\n";
                            }
                        }

                        if ($html_table)
                        {
                            $this->sql_report .= '</table><br>';
                        }
                    }

                    $this->sql_report .= "<hr>\n";
                }
// This is broken ...
//              $this->open_queries[] = $this->query_result;
            }

            if (!empty($cache_result))
            {
                $cache->sql_save($query, $this->query_result);
                $popped = array_pop($this->open_queries);
                if ($popped instanceof mysqli_result)
                {
                    mysqli_free_result($popped);
                }
            }
        }
        else
        {
            return false;
        }

        return ($this->query_result) ? $this->query_result : false;
    }

    // 20030406 Ashe: switched up $total and $offset as per MySQL manual
    function sql_query_limit($query, $total, $offset = 0, $expire_time = 0)
    {
        if ($query != '')
        {
            $this->query_result = false;
            $this->num_queries++;
            if ($this->DebugSQL)
                $this->sql_list .= "\n\t$query";

            // if $total is set to 0 we do not want to limit the number of rows
            if ($total == 0)
            {
                $total = -1;
            }

            $query .= ' LIMIT ' . ((!empty($offset)) ? $offset . ', ' . $total : $total);

            return $this->sql_query($query, $expire_time);
        }
        else
        {
            return false;
        }
    }

    // Idea for this from Ikonboard
    function sql_build_array($query, $assoc_ary = false)
    {
        if (!is_array($assoc_ary))
        {
            return false;
        }

        $fields = array();
        $values = array();
        if ($query == 'INSERT')
        {
            foreach ($assoc_ary as $key => $var)
            {
                $fields[] = $key;

                if (is_null($var))
                {
                    $values[] = 'NULL';
                }
                elseif (is_string($var))
                {
                    $values[] = "'" . $this->sql_escape($var) . "'";
                }
                else
                {
                    $values[] = (is_bool($var)) ? intval($var) : $var;
                }
            }

            $query = ' (' . implode(',', $fields) . ') VALUES (' . implode(',',$values) . ')';
        }
        else if ($query == 'UPDATE')
        {
            $values = array();
            foreach ($assoc_ary as $key => $var)
            {
                if (is_null($var))
                {
                    $values[] = "$key = NULL";
                }
                elseif (is_string($var))
                {
                    $values[] = "$key = '" . $this->sql_escape($var) . "'";
                }
                else
                {
                    $values[] = (is_bool($var)) ? "$key = " . intval($var) : "$key = $var";
                }
            }
            $query = implode(', ', $values);
        }

        return $query;
    }

    // Other query methods
    //
    // NOTE :: Want to remove _ALL_ reliance on sql_numrows from core code ...
    //         don't want this here by a middle Milestone
    function sql_numrows($query_id = false)
    {
        if (!$query_id)
        {
            $query_id = $this->query_result;
        }

        if (!$query_id)
        {
            return false;
        }
        try {
            return mysqli_num_rows($query_id);
        } catch (mysqli_sql_exception | TypeError $e) {
            return false;
        }
    }

    function sql_affectedrows()
    {
        if (!$this->db_connect_id)
        {
            return false;
        }
        try {
            return mysqli_affected_rows($this->db_connect_id);
        } catch (mysqli_sql_exception $e) {
            return false;
        }
    }

    function sql_fetchrow($query_id = 0)
    {
        global $cache;

        if (!$query_id)
        {
            $query_id = $this->query_result;
        }

        /*
        if ($cache->sql_exists($query_id))
        {
            return $cache->sql_fetchrow($query_id);
        }
        */

        $row = false;
        if ($query_id)
        {
            try {
                $row = mysqli_fetch_assoc($query_id) ?? false;
            } catch (mysqli_sql_exception | TypeError $e) {
                $row = false;
            }
        }
        if ($row && $this->convertToUtf8) {
            foreach ($row as $k => $v) {
                if (is_string($v) && !mb_check_encoding($v, 'UTF-8')) {
                    $c = iconv('CP1250', 'UTF-8//IGNORE', $v);
                    if ($c !== false) $row[$k] = $c;
                }
            }
        }
        return $row;
    }

    function sql_fetchrowset($query_id = 0)
    {
        if (!$query_id)
        {
            $query_id = $this->query_result;
        }
        if ($query_id)
        {
            unset($this->rowset[$query_id]);
            unset($this->row[$query_id]);
            while ($this->rowset[$query_id] = $this->sql_fetchrow($query_id))
            {
                $result[] = $this->rowset[$query_id];
            }
            return $result;
        }
        return false;
    }

    function sql_fetchfield($field, $rownum = -1, $query_id = 0)
    {
        if (!$query_id)
        {
            $query_id = $this->query_result;
        }
        if ($query_id)
        {
            if ($rownum > -1)
            {
                $result = null;
                try {
                    if (mysqli_data_seek($query_id, $rownum)) {
                        $fetch = mysqli_fetch_assoc($query_id);
                        if (isset($fetch[$field])) {
                            $result = $fetch[$field];
                        }
                    }
                } catch (mysqli_sql_exception | TypeError $e) {
                    $result = null;
                }
            }
            else
            {
                if (empty($this->row[$query_id]) && empty($this->rowset[$query_id]))
                {
                    if ($this->sql_fetchrow())
                    {
                        $result = $this->row[$query_id][$field];
                    }
                }
                else
                {
                    if ($this->rowset[$query_id])
                    {
                        $result = $this->rowset[$query_id][$field];
                    }
                    elseif ($this->row[$query_id])
                    {
                        $result = $this->row[$query_id][$field];
                    }
                }
            }
            return $result;
        }
        return false;
    }

    function sql_rowseek($rownum, $query_id = 0)
    {
        if (!$query_id)
        {
            $query_id = $this->query_result;
        }

        if (!$query_id)
        {
            return false;
        }
        try {
            return mysqli_data_seek($query_id, $rownum);
        } catch (mysqli_sql_exception | TypeError $e) {
            return false;
        }
    }

    function sql_fetch_array($res)
    {
        $row = false;
        if ($res)
        {
            try {
                $row = mysqli_fetch_array($res) ?? false;
            } catch (mysqli_sql_exception | TypeError $e) {
                $row = false;
            }
        }
        if ($row && $this->convertToUtf8) {
            foreach ($row as $k => $v) {
                if (is_string($v) && !mb_check_encoding($v, 'UTF-8')) {
                    $c = iconv('CP1250', 'UTF-8//IGNORE', $v);
                    if ($c !== false) $row[$k] = $c;
                }
            }
        }
        return $row;
    }

    function sql_nextid()
    {
        if (!$this->db_connect_id)
        {
            return false;
        }
        try {
            return mysqli_insert_id($this->db_connect_id);
        } catch (mysqli_sql_exception $e) {
            return false;
        }
    }

    function sql_freeresult($query_id = false)
    {
        if (!$query_id)
        {
            $query_id = $this->query_result;
        }
        if ($query_id instanceof mysqli_result) {
            mysqli_free_result($query_id);
            return true;
        } else {
            return false;
        }
    }

    function sql_escape($msg)
    {
        // stripslashes removed - magic_quotes_gpc was removed in PHP 5.4
        return mysqli_real_escape_string($this->db_connect_id, $msg);
    }

    function sql_error($sql = '')
    {
        if ($sql != '') {
            error_log('SQL in error: ' . str_replace(array("\n", "\r"), '', $sql)); // NOSONAR - newlines stripped
        }
        $result = array(
            'message' => ($this->db_connect_id) ? mysqli_error($this->db_connect_id) : mysqli_connect_error(),
            'code' => ($this->db_connect_id) ? mysqli_errno($this->db_connect_id) : mysqli_connect_errno()
        );

        if (!$this->return_on_error)
        {
            if ($this->transaction)
            {
                $this->sql_transaction('rollback');
            }

            $the_query = '';
            if (isset($_SERVER['QUERY_STRING']) && !empty($_SERVER['QUERY_STRING'])) $the_query = $_SERVER['QUERY_STRING'];
            if (empty($the_query) && isset($_ENV['QUERY_STRING'])) $the_query = $_ENV['QUERY_STRING'];

            $this_page = (!empty($_SERVER['PHP_SELF'])) ? $_SERVER['PHP_SELF'] : ($_ENV['PHP_SELF'] ?? '');
            $this_page .= '&' . $the_query;

            // Escape all user-controllable and internal data to prevent XSS
            $esc_layer = htmlspecialchars(SQL_LAYER, ENT_QUOTES, 'UTF-8');
            $esc_error = htmlspecialchars(($this->db_connect_id) ? mysqli_error($this->db_connect_id) : mysqli_connect_error(), ENT_QUOTES, 'UTF-8');
            $esc_page = htmlspecialchars($this_page, ENT_QUOTES, 'UTF-8');
            $esc_sql = ($sql != '') ? '<br /><br /><u>SQL</u><br /><br />' . htmlspecialchars($sql, ENT_QUOTES, 'UTF-8') : '';

            $message = '<u>SQL ERROR</u> [ ' . $esc_layer . ' ]<br /><br />' . $esc_error . '<br /><br /><u>CALLING PAGE</u><br /><br />'  . $esc_page . $esc_sql . '<br />';
            trigger_error($message, E_USER_ERROR);
        }
        return $result;
    }

} // class sql_db

} // if ... define
