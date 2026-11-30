-- Jalankan sekali dalam phpMyAdmin (database Nuvapix)

CREATE TABLE IF NOT EXISTS billplz_payments (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  bill_id    VARCHAR(32)  NOT NULL UNIQUE,
  user_id    INT          NOT NULL,
  plan_key   VARCHAR(32)  NOT NULL,
  amount     INT          NOT NULL,            -- sen
  status     ENUM('pending','paid','failed') NOT NULL DEFAULT 'pending',
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  paid_at    DATETIME     NULL,
  INDEX (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tambah lajur plan pada jadual pengguna.
-- LANGKAU baris ini jika jadual `users` sudah ada lajur plan / plan_expires.
ALTER TABLE users
  ADD COLUMN plan         VARCHAR(16) NOT NULL DEFAULT 'free',
  ADD COLUMN plan_expires DATETIME    NULL;
