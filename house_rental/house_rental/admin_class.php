<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
ini_set('display_errors', 1);

class Action
{
    private $db;

    public function __construct()
    {
        ob_start();
        include 'db_connect.php';
        $this->db = $conn;
    }

    public function __destruct()
    {
        if ($this->db) {
            $this->db->close();
        }
        if (ob_get_level() > 0) {
            ob_end_flush();
        }
    }

    public function login()
    {
        extract($_POST);
        $username = $username ?? '';
        $password = $password ?? '';
        $qry = $this->db->query(
            "SELECT * FROM users WHERE username = ? AND password = ?",
            [$username, md5($password)]
        );
        if ($qry && $qry->num_rows > 0) {
            foreach ($qry->fetch_array() as $key => $value) {
                if ($key != 'password' && !is_numeric($key)) {
                    $_SESSION['login_' . $key] = $value;
                }
            }
            if ($_SESSION['login_type'] != 1) {
                foreach ($_SESSION as $key => $value) {
                    unset($_SESSION[$key]);
                }
                return 2;
            }
            return 1;
        }
        return 3;
    }

    public function login2()
    {
        extract($_POST);
        if (isset($email)) {
            $username = $email;
        }
        $username = $username ?? '';
        $password = $password ?? '';
        $qry = $this->db->query(
            "SELECT * FROM users WHERE username = ? AND password = ?",
            [$username, md5($password)]
        );
        if ($qry && $qry->num_rows > 0) {
            foreach ($qry->fetch_array() as $key => $value) {
                if ($key != 'password' && !is_numeric($key)) {
                    $_SESSION['login_' . $key] = $value;
                }
            }
            if (!empty($_SESSION['login_alumnus_id']) && $_SESSION['login_alumnus_id'] > 0) {
                $bio = $this->db->query(
                    "SELECT * FROM alumnus_bio WHERE id = ?",
                    [(int) $_SESSION['login_alumnus_id']]
                );
                if ($bio && $bio->num_rows > 0) {
                    foreach ($bio->fetch_array() as $key => $value) {
                        if ($key != 'password' && !is_numeric($key)) {
                            $_SESSION['bio'][$key] = $value;
                        }
                    }
                }
            }
            if (($_SESSION['bio']['status'] ?? 0) != 1) {
                foreach ($_SESSION as $key => $value) {
                    unset($_SESSION[$key]);
                }
                return 2;
            }
            return 1;
        }
        return 3;
    }

    public function logout()
    {
        session_destroy();
        foreach ($_SESSION as $key => $value) {
            unset($_SESSION[$key]);
        }
        header("location:login.php");
    }

    public function logout2()
    {
        session_destroy();
        foreach ($_SESSION as $key => $value) {
            unset($_SESSION[$key]);
        }
        header("location:../index.php");
    }

    public function save_user()
    {
        extract($_POST);
        $id = isset($id) ? trim((string) $id) : '';
        $name = $name ?? '';
        $username = $username ?? '';

        if ($id === '') {
            $chk = $this->db->query("SELECT id FROM users WHERE username = ?", [$username]);
        } else {
            $chk = $this->db->query("SELECT id FROM users WHERE username = ? AND id != ?", [$username, (int) $id]);
        }
        if ($chk && $chk->num_rows > 0) {
            return 2;
        }

        if ($id === '') {
            $userType = isset($type) ? (int) $type : 2;
            $passHash = md5($password ?? '');
            $save = $this->db->query(
                "INSERT INTO users (name, username, password, type) VALUES (?, ?, ?, ?)",
                [$name, $username, $passHash, $userType]
            );
        } else {
            $fields = ['name = ?', 'username = ?'];
            $params = [$name, $username];
            if (!empty($password)) {
                $fields[] = 'password = ?';
                $params[] = md5($password);
            }
            if (isset($type) && $type !== '') {
                $fields[] = 'type = ?';
                $params[] = (int) $type;
            }
            $params[] = (int) $id;
            $save = $this->db->query(
                "UPDATE users SET " . implode(', ', $fields) . " WHERE id = ?",
                $params
            );
        }

        if ($save) {
            return 1;
        }
    }

    public function delete_user()
    {
        extract($_POST);
        $delete = $this->db->query("DELETE FROM users WHERE id = ?", [(int) ($id ?? 0)]);
        if ($delete) {
            return 1;
        }
    }

    public function save_settings()
    {
        extract($_POST);
        $cleanName = str_replace("'", "&#x2019;", $name ?? '');
        $cleanAbout = htmlentities(str_replace("'", "&#x2019;", $about ?? ''));
        $email = $email ?? '';
        $contact = $contact ?? '';
        $coverImg = null;

        if (!empty($_FILES['img']['tmp_name'])) {
            $fname = strtotime(date('y-m-d H:i')) . '_' . basename($_FILES['img']['name']);
            if (move_uploaded_file($_FILES['img']['tmp_name'], 'assets/uploads/' . $fname)) {
                $coverImg = $fname;
            }
        }

        $chk = $this->db->query("SELECT id FROM system_settings");
        if ($chk && $chk->num_rows > 0) {
            if ($coverImg !== null) {
                $save = $this->db->query(
                    "UPDATE system_settings SET name = ?, email = ?, contact = ?, about_content = ?, cover_img = ?",
                    [$cleanName, $email, $contact, $cleanAbout, $coverImg]
                );
            } else {
                $save = $this->db->query(
                    "UPDATE system_settings SET name = ?, email = ?, contact = ?, about_content = ?",
                    [$cleanName, $email, $contact, $cleanAbout]
                );
            }
        } else {
            $save = $this->db->query(
                "INSERT INTO system_settings (name, email, contact, about_content, cover_img) VALUES (?, ?, ?, ?, ?)",
                [$cleanName, $email, $contact, $cleanAbout, $coverImg ?? '']
            );
        }

        if ($save) {
            $query = $this->db->query("SELECT * FROM system_settings LIMIT 1");
            if ($query && $query->num_rows > 0) {
                foreach ($query->fetch_array() as $key => $value) {
                    if (!is_numeric($key)) {
                        $_SESSION['system'][$key] = $value;
                    }
                }
            }
            return 1;
        }
    }

    public function save_category()
    {
        extract($_POST);
        $id = isset($id) ? trim((string) $id) : '';
        $name = $name ?? '';
        if ($id === '') {
            $save = $this->db->query("INSERT INTO categories (name) VALUES (?)", [$name]);
        } else {
            $save = $this->db->query("UPDATE categories SET name = ? WHERE id = ?", [$name, (int) $id]);
        }
        if ($save) {
            return 1;
        }
    }

    public function delete_category()
    {
        extract($_POST);
        $delete = $this->db->query("DELETE FROM categories WHERE id = ?", [(int) ($id ?? 0)]);
        if ($delete) {
            return 1;
        }
    }

    public function save_house()
    {
        extract($_POST);
        $id = isset($id) ? trim((string) $id) : '';
        $houseNo = $house_no ?? '';
        $description = $description ?? '';
        $categoryId = (int) ($category_id ?? 0);
        $price = (float) ($price ?? 0);

        if ($id === '') {
            $chk = $this->db->query("SELECT id FROM houses WHERE house_no = ?", [$houseNo]);
        } else {
            $chk = $this->db->query("SELECT id FROM houses WHERE house_no = ? AND id != ?", [$houseNo, (int) $id]);
        }
        if ($chk && $chk->num_rows > 0) {
            return 2;
        }

        if ($id === '') {
            $save = $this->db->query(
                "INSERT INTO houses (house_no, description, category_id, price) VALUES (?, ?, ?, ?)",
                [$houseNo, $description, $categoryId, $price]
            );
        } else {
            $save = $this->db->query(
                "UPDATE houses SET house_no = ?, description = ?, category_id = ?, price = ? WHERE id = ?",
                [$houseNo, $description, $categoryId, $price, (int) $id]
            );
        }
        if ($save) {
            return 1;
        }
    }

    public function delete_house()
    {
        extract($_POST);
        $delete = $this->db->query("DELETE FROM houses WHERE id = ?", [(int) ($id ?? 0)]);
        if ($delete) {
            return 1;
        }
    }

    public function save_tenant()
    {
        extract($_POST);
        $id = isset($id) ? trim((string) $id) : '';
        $firstname = $firstname ?? '';
        $lastname = $lastname ?? '';
        $middlename = $middlename ?? '';
        $email = $email ?? '';
        $contact = $contact ?? '';
        $houseId = (int) ($house_id ?? 0);
        $dateIn = $date_in ?? date('Y-m-d');

        if ($id === '') {
            $save = $this->db->query(
                "INSERT INTO tenants (firstname, lastname, middlename, email, contact, house_id, date_in) VALUES (?, ?, ?, ?, ?, ?, ?)",
                [$firstname, $lastname, $middlename, $email, $contact, $houseId, $dateIn]
            );
        } else {
            $save = $this->db->query(
                "UPDATE tenants SET firstname = ?, lastname = ?, middlename = ?, email = ?, contact = ?, house_id = ?, date_in = ? WHERE id = ?",
                [$firstname, $lastname, $middlename, $email, $contact, $houseId, $dateIn, (int) $id]
            );
        }
        if ($save) {
            return 1;
        }
    }

    public function delete_tenant()
    {
        extract($_POST);
        $delete = $this->db->query("UPDATE tenants SET status = 0 WHERE id = ?", [(int) ($id ?? 0)]);
        if ($delete) {
            return 1;
        }
    }

    public function get_tdetails()
    {
        extract($_POST);
        $id = (int) ($id ?? 0);
        $pid = (int) ($pid ?? 0);
        $data = [];

        $tenants = $this->db->query(
            "SELECT t.*, (COALESCE(t.lastname,'') || ', ' || COALESCE(t.firstname,'') || ' ' || COALESCE(t.middlename,'')) AS name, h.house_no, h.price
             FROM tenants t
             INNER JOIN houses h ON h.id = t.house_id
             WHERE t.id = ?",
            [$id]
        );
        if ($tenants && $tenants->num_rows > 0) {
            foreach ($tenants->fetch_array() as $k => $v) {
                if (!is_numeric($k)) {
                    $$k = $v;
                }
            }
        }

        $date_in = $date_in ?? date('Y-m-d');
        $price = (float) ($price ?? 0);
        $name = $name ?? '';

        $months = abs(strtotime(date('Y-m-d') . " 23:59:59") - strtotime($date_in . " 23:59:59"));
        $months = floor($months / (30 * 60 * 60 * 24));
        $data['months'] = $months;
        $payable = abs($price * $months);
        $data['payable'] = number_format($payable, 2);

        $paid = $this->db->query(
            "SELECT COALESCE(SUM(amount), 0) AS paid FROM payments WHERE id != ? AND tenant_id = ?",
            [$pid, $id]
        );
        $last_payment = $this->db->query(
            "SELECT * FROM payments WHERE id != ? AND tenant_id = ? ORDER BY datetime(date_created) DESC LIMIT 1",
            [$pid, $id]
        );

        $paidAmount = ($paid && $paid->num_rows > 0) ? (float) ($paid->fetch_array()['paid'] ?? 0) : 0.0;
        $data['paid'] = number_format($paidAmount, 2);
        $data['last_payment'] = ($last_payment && $last_payment->num_rows > 0)
            ? date("M d, Y", strtotime($last_payment->fetch_array()['date_created']))
            : 'N/A';
        $data['outstanding'] = number_format($payable - $paidAmount, 2);
        $data['price'] = number_format($price, 2);
        $data['name'] = ucwords($name);
        $data['rent_started'] = date('M d, Y', strtotime($date_in));

        return json_encode($data);
    }

    public function save_payment()
    {
        extract($_POST);
        $id = isset($id) ? trim((string) $id) : '';
        $tenantId = (int) ($tenant_id ?? 0);
        $invoice = $invoice ?? '';
        $amount = (float) ($amount ?? 0);

        if ($id === '') {
            $save = $this->db->query(
                "INSERT INTO payments (tenant_id, invoice, amount, date_created) VALUES (?, ?, ?, ?)",
                [$tenantId, $invoice, $amount, date('Y-m-d H:i:s')]
            );
        } else {
            $save = $this->db->query(
                "UPDATE payments SET tenant_id = ?, invoice = ?, amount = ? WHERE id = ?",
                [$tenantId, $invoice, $amount, (int) $id]
            );
        }

        if ($save) {
            return 1;
        }
    }

    public function delete_payment()
    {
        extract($_POST);
        $delete = $this->db->query("DELETE FROM payments WHERE id = ?", [(int) ($id ?? 0)]);
        if ($delete) {
            return 1;
        }
    }
}
