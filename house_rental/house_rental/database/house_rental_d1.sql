-- Cloudflare D1 (SQLite) Schema & Seed Data for House Rental Management System

CREATE TABLE IF NOT EXISTS categories (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL
);

INSERT OR IGNORE INTO categories (id, name) VALUES
(1, 'Duplex'),
(2, 'Single-Family Home'),
(3, 'Multi-Family Home'),
(4, '2-story house');

CREATE TABLE IF NOT EXISTS houses (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  house_no TEXT NOT NULL,
  category_id INTEGER NOT NULL,
  description TEXT NOT NULL,
  price REAL NOT NULL
);

INSERT OR IGNORE INTO houses (id, house_no, category_id, description, price) VALUES
(1, '623', 4, 'Sample', 2500);

CREATE TABLE IF NOT EXISTS payments (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  tenant_id INTEGER NOT NULL,
  amount REAL NOT NULL,
  invoice TEXT NOT NULL,
  date_created TEXT NOT NULL DEFAULT (datetime('now'))
);

INSERT OR IGNORE INTO payments (id, tenant_id, amount, invoice, date_created) VALUES
(1, 2, 2500, '123456', '2020-10-26 11:29:35'),
(2, 2, 7500, '136654', '2020-10-26 11:30:21');

CREATE TABLE IF NOT EXISTS system_settings (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  email TEXT NOT NULL,
  contact TEXT NOT NULL,
  cover_img TEXT NOT NULL,
  about_content TEXT NOT NULL
);

INSERT OR IGNORE INTO system_settings (id, name, email, contact, cover_img, about_content) VALUES
(1, 'House Rental Management System', 'info@sample.comm', '+6948 8542 623', '1603344720_1602738120_pngtree-purple-hd-business-banner-image_5493.jpg', '&lt;p style=&quot;text-align: center; background: transparent; position: relative;&quot;&gt;&lt;span style=&quot;color: rgb(0, 0, 0); font-family: &amp;quot;Open Sans&amp;quot;, Arial, sans-serif; font-weight: 400; text-align: justify;&quot;&gt;&amp;nbsp;is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industry&rsquo;s standard dummy text ever since the 1500s, when an unknown printer took a galley of type and scrambled it to make a type specimen book. It has survived not only five centuries, but also the leap into electronic typesetting, remaining essentially unchanged. It was popularised in the 1960s with the release of Letraset sheets containing Lorem Ipsum passages, and more recently with desktop publishing software like Aldus PageMaker including versions of Lorem Ipsum.&lt;/span&gt;&lt;br&gt;&lt;/p&gt;&lt;p style=&quot;text-align: center; background: transparent; position: relative;&quot;&gt;&lt;br&gt;&lt;/p&gt;&lt;p style=&quot;text-align: center; background: transparent; position: relative;&quot;&gt;&lt;br&gt;&lt;/p&gt;&lt;p&gt;&lt;/p&gt;');

CREATE TABLE IF NOT EXISTS tenants (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  firstname TEXT NOT NULL,
  middlename TEXT NOT NULL,
  lastname TEXT NOT NULL,
  email TEXT NOT NULL,
  contact TEXT NOT NULL,
  house_id INTEGER NOT NULL,
  status INTEGER NOT NULL DEFAULT 1,
  date_in TEXT NOT NULL
);

INSERT OR IGNORE INTO tenants (id, firstname, middlename, lastname, email, contact, house_id, status, date_in) VALUES
(2, 'John', 'C', 'Smith', 'jsmith@sample.com', '+18456-5455-55', 1, 1, '2020-07-02');

CREATE TABLE IF NOT EXISTS users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  username TEXT NOT NULL,
  password TEXT NOT NULL,
  type INTEGER NOT NULL DEFAULT 2
);

INSERT OR IGNORE INTO users (id, name, username, password, type) VALUES
(1, 'Administrator', 'admin', '0192023a7bbd73250516f069df18b500', 1);
