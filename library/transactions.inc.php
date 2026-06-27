<?php

use OpenEMR\Common\Session\SessionWrapperFactory;

function getTransById($id, $cols = "*")
{
    $row = sqlQuery("SELECT " . escape_sql_column_name(process_cols_escape($cols), ['transactions']) . " FROM transactions WHERE id = ?", [$id]);
    $fres = sqlStatement("SELECT field_id, field_value FROM lbt_data WHERE form_id = ?", [$id]);
    while ($frow = sqlFetchArray($fres)) {
        $row[$frow['field_id']] = $frow['field_value'];
    }

    return $row;
}

function getTransByPid($pid, $cols = "*")
{
    $res = sqlStatement("select " . escape_sql_column_name(process_cols_escape($cols), ['transactions']) . " from transactions where pid = ? " .
    "order by date DESC", [$pid]);

    $all = [];
    $formIds = [];

    for ($iter = 0; $row = sqlFetchArray($res); $iter++) {
        $formIds[] = $row['id'];
        $all[$iter] = $row;
    }

    if (!empty($formIds)) {
        $placeholders = implode(',', array_fill(0, count($formIds), '?'));
        $fres = sqlStatement(
            "SELECT form_id, field_id, field_value FROM lbt_data WHERE form_id IN ($placeholders)",
            $formIds
        );

        $lbtIndex = [];
        while ($frow = sqlFetchArray($fres)) {
            $lbtIndex[$frow['form_id']][$frow['field_id']] = $frow['field_value'];
        }

        foreach ($all as $iter => $row) {
            if (isset($lbtIndex[$row['id']])) {
                foreach ($lbtIndex[$row['id']] as $fieldId => $fieldValue) {
                    $all[$iter][$fieldId] = $fieldValue;
                }
            }
        }
    }

    return $all;
}

function newTransaction(
    $pid,
    $body,
    $title,
    $authorized = "0",
    $status = "1",
    $assigned_to = "*"
) {

    $session = SessionWrapperFactory::getInstance()->getActiveSession();
    $body = add_escape_custom($body);
    $id = sqlInsert("insert into transactions ( " .
    "date, title, pid, user, groupname, authorized " .
    ") values ( " .
    "NOW(), '$title', '$pid', '" . $session->get('authUser') .
    "', '" . $session->get('authProvider') . "', '$authorized' " .
    ")");
    sqlStatement(
        "INSERT INTO lbt_data (form_id, field_id, field_value) VALUES (?, ?, ?)",
        [$id, 'body', $body]
    );
    return $id;
}

function authorizeTransaction($id, $authorized = "1"): void
{
    sqlQuery("update transactions set authorized = ? where " .
    "id = ?", [$authorized, $id]);
}
