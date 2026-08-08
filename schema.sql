CREATE DATABASE IF NOT EXISTS lesson_sum CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE lesson_sum;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  display_name VARCHAR(80),
  email VARCHAR(120) UNIQUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE subjects (
  id INT AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(120) UNIQUE NOT NULL,
  name VARCHAR(200) NOT NULL
);

CREATE TABLE lessons (
  id INT AUTO_INCREMENT PRIMARY KEY,
  subject_id INT,
  slug VARCHAR(160) UNIQUE,
  title VARCHAR(255) NOT NULL,
  source_type ENUM('text','image','video') DEFAULT 'text',
  original_path VARCHAR(500),
  transcript_path VARCHAR(500),
  content_long MEDIUMTEXT,
  summary_tldr TEXT,
  summary_points TEXT,
  glossary JSON,
  examples JSON,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  published TINYINT(1) DEFAULT 1,
  FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE SET NULL
);

CREATE TABLE sections (
  id INT AUTO_INCREMENT PRIMARY KEY,
  lesson_id INT NOT NULL,
  position INT NOT NULL,
  heading VARCHAR(255),
  body MEDIUMTEXT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
);

CREATE TABLE tags (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) UNIQUE NOT NULL
);
CREATE TABLE lesson_tags (
  lesson_id INT,
  tag_id INT,
  PRIMARY KEY (lesson_id, tag_id),
  FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE,
  FOREIGN KEY (tag_id) REFERENCES tags(id) ON DELETE CASCADE
);

ALTER TABLE lessons ADD FULLTEXT ft_lesson(title, content_long, summary_tldr, summary_points);
ALTER TABLE sections ADD FULLTEXT ft_section(heading, body);

CREATE TABLE progress (
  user_id INT,
  lesson_id INT,
  last_section INT DEFAULT 0,
  percent TINYINT DEFAULT 0,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, lesson_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
);

CREATE TABLE flashcards (
  id INT AUTO_INCREMENT PRIMARY KEY,
  lesson_id INT NOT NULL,
  front TEXT NOT NULL,
  back TEXT NOT NULL,
  ease FLOAT DEFAULT 2.5,
  interval_days INT DEFAULT 0,
  due_date DATE DEFAULT CURDATE(),
  lapses INT DEFAULT 0,
  FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
);

CREATE TABLE quizzes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  lesson_id INT NOT NULL,
  title VARCHAR(200),
  FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
);
CREATE TABLE quiz_questions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  quiz_id INT NOT NULL,
  q TEXT NOT NULL,
  choices JSON,
  answer VARCHAR(8),
  explanation TEXT,
  FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE
);

ALTER TABLE lessons 
  ADD FULLTEXT ft_lessons (title, content_long, summary_tldr, summary_points);

CREATE TABLE chats (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE chat_messages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  chat_id INT NOT NULL,
  role ENUM('user','assistant') NOT NULL,
  content MEDIUMTEXT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX(chat_id)
);

CREATE TABLE IF NOT EXISTS user_terms (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  term VARCHAR(255) NOT NULL,
  alias VARCHAR(255) NOT NULL,
  weight FLOAT DEFAULT 1.0,
  UNIQUE KEY uq_user_terms (user_id, term, alias)
);

CREATE TABLE IF NOT EXISTS user_notes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  lesson_slug VARCHAR(255) NULL,
  note MEDIUMTEXT NOT NULL,
  tags VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS user_qa (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  lesson_slug VARCHAR(255) NULL,
  question TEXT NOT NULL,
  answer MEDIUMTEXT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS chat_feedback (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  prompt TEXT NOT NULL,
  answer MEDIUMTEXT NOT NULL,
  good TINYINT(1) NOT NULL,
  lesson_slug VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS study_events (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  lesson_id INT NULL,
  kind ENUM('open','section','complete') NOT NULL,
  seconds INT DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX(user_id), INDEX(created_at)
);
CREATE TABLE IF NOT EXISTS card_reviews (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  flashcard_id INT NOT NULL,
  score TINYINT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX(user_id), INDEX(created_at)
);