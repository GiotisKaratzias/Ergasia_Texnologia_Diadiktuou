USE demo_site;

INSERT INTO users (firstname, lastname, username, email, password_hash)
VALUES ('Demo', 'User', 'demo', 'demo@example.com', '$2y$10$dummydummydummydummydummydummydummyhash');

INSERT INTO lists (user_id, title, description, is_public)
VALUES (LAST_INSERT_ID(), 'Αγαπημένα', 'Τα αγαπημένα μου videos', 1);

INSERT INTO list_items (list_id, user_id, title, youtube_url, youtube_id)
VALUES (LAST_INSERT_ID(), 1, 'PHP Tutorial', 'https://www.youtube.com/watch?v=xyz123', 'xyz123');
