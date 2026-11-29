<?php
namespace Victi\MyGameLibrary\Models;
use PDO;

class Game {
    public const TOP_GAMES_SIZE = 5;

    private $conn;

    public function __construct($db) {
        $this->conn = $db;
    }

    /**
     * Jogos mais adicionados às bibliotecas (só título e capa; nenhum dado de usuário).
     * Usado na landing page.
     */
    public function getPopularGames($limit = 6) {
        $limit = max(1, min(12, (int) $limit));
        $sql = "SELECT g.id, g.title, g.cover_image, COUNT(ug.game_id) AS total
                FROM games g JOIN user_games ug ON g.id = ug.game_id
                WHERE g.cover_image IS NOT NULL
                  AND (g.cover_image LIKE 'https://%' OR g.cover_image LIKE 'http://%')
                GROUP BY g.id, g.title, g.cover_image
                ORDER BY total DESC, g.id DESC
                LIMIT $limit";
        $rows = $this->conn->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        // Páginas em HTTPS bloqueiam imagens http://, então sobe o protocolo.
        foreach ($rows as &$row) {
            $row['cover_image'] = preg_replace('#^http://#i', 'https://', $row['cover_image']);
        }
        return $rows;
    }

    public function addGame($external_id, $title, $platform, $genre, $release_date, $cover_image) {
        $sql = "INSERT INTO games (external_id, title, platform, genre, release_date, cover_image) VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = $this->conn->prepare($sql);
        if ($stmt->execute([$external_id, $title, $platform, $genre, $release_date, $cover_image])) {
            return $this->conn->lastInsertId();
        }
        return false;
    }

    public function findGameByExternalId($external_id) {
        $sql = "SELECT id FROM games WHERE external_id = ? LIMIT 1";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([$external_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Forma "achatada" do título, para reconhecer o mesmo jogo vindo de fontes diferentes
     * ("ELDEN RING" da Steam x "Elden Ring" da IGDB, "Dark Souls III" x "Dark Souls 3").
     */
    public static function titleMatchKey($title) {
        static $roman = ['xx' => '20', 'xix' => '19', 'xviii' => '18', 'xvii' => '17', 'xvi' => '16',
            'xv' => '15', 'xiv' => '14', 'xiii' => '13', 'xii' => '12', 'xi' => '11', 'x' => '10',
            'ix' => '9', 'viii' => '8', 'vii' => '7', 'vi' => '6', 'v' => '5', 'iv' => '4',
            'iii' => '3', 'ii' => '2'];
        $text = mb_strtolower(html_entity_decode((string) $title, ENT_QUOTES, 'UTF-8'));
        $text = str_replace(['™', '®', '©'], '', $text);
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text);
        $words = array_map(fn($w) => $roman[$w] ?? $w, preg_split('/\s+/', trim($text)));
        return implode(' ', $words);
    }

    /**
     * Procura um jogo já salvo com o mesmo título (ver titleMatchKey) e o mesmo ano de
     * lançamento (ou sem ano em um dos lados). Evita duplicar o jogo quando ele chega por
     * outra fonte (ex.: fallback da Steam com a IGDB fora do ar).
     */
    public function findGameByTitleAndYear($title, $release_date) {
        $key = self::titleMatchKey($title);
        if ($key === '') {
            return false;
        }
        $year = $release_date ? substr((string) $release_date, 0, 4) : null;

        // Filtro grosso no SQL pela primeira palavra; a comparação exata é no PHP
        $first = explode(' ', $key)[0];
        $stmt = $this->conn->prepare("SELECT id, title, release_date FROM games WHERE title LIKE ? ORDER BY id ASC LIMIT 50");
        $stmt->execute(['%' . $first . '%']);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (self::titleMatchKey($row['title']) !== $key) {
                continue;
            }
            $rowYear = $row['release_date'] ? substr((string) $row['release_date'], 0, 4) : null;
            if ($year === null || $rowYear === null || $year === $rowYear) {
                return ['id' => $row['id']];
            }
        }
        return false;
    }

    public function getGameById($game_id) {
        $sql = "SELECT * FROM games WHERE id = ? LIMIT 1";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([$game_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // A FUNÇÃO QUE ESTAVA A FALTAR E CAUSOU O ERRO FATAL!
    public function addGameToUser($user_id, $game_id, $status = 'Backlog') {
        $sql = "INSERT INTO user_games (user_id, game_id, status) VALUES (?, ?, ?)";
        $stmt = $this->conn->prepare($sql);
        return $stmt->execute([$user_id, $game_id, $status]);
    }

    public function checkUserGame($user_id, $game_id) {
        $sql = "SELECT 1 FROM user_games WHERE user_id = ? AND game_id = ? LIMIT 1";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([$user_id, $game_id]);
        return $stmt->fetch() !== false;
    }

    private function buildLibraryFilter($user_id, $status, $search, $tag) {
        $where = "ug.user_id = ?";
        $params = [$user_id];

        if (!empty($search)) {
            $where .= " AND g.title LIKE ?";
            $params[] = '%' . $search . '%';
        }

        if (!empty($status)) {
            $where .= " AND ug.status = ?";
            $params[] = $status;
        }

        if (!empty($tag)) {
            $where .= " AND EXISTS (
                SELECT 1
                FROM game_tags gt
                INNER JOIN tags t ON t.id = gt.tag_id
                WHERE gt.user_id = ug.user_id
                    AND gt.game_id = g.id
                    AND t.name = ?
            )";
            $params[] = $tag;
        }

        return [$where, $params];
    }

    /** Ordenações permitidas na biblioteca (whitelist: nunca entra texto do usuário no ORDER BY). */
    public const LIBRARY_SORTS = [
        'recent'     => 'ug.id DESC',
        'oldest'     => 'ug.id ASC',
        'title'      => 'g.title ASC',
        'title_desc' => 'g.title DESC',
        'rating'     => 'ug.rating DESC, ug.id DESC',
        'hours'      => 'ug.time_spent_hours IS NULL, ug.time_spent_hours DESC, ug.id DESC',
        'completed'  => 'ug.completion_date IS NULL, ug.completion_date DESC, ug.id DESC',
    ];

    /** Rótulos das ordenações, na ordem em que aparecem nos selects. */
    public const LIBRARY_SORT_LABELS = [
        'recent'     => 'Adicionados: mais recentes',
        'oldest'     => 'Adicionados: mais antigos',
        'title'      => 'Nome (A-Z)',
        'title_desc' => 'Nome (Z-A)',
        'rating'     => 'Maior nota',
        'hours'      => 'Mais horas jogadas',
        'completed'  => 'Zerados mais recentes',
    ];

    public function getGamesByUserId($user_id, $status = null, $search = null, $tag = null, $page = 1, $perPage = 24, $sort = 'recent') {
        [$whereSql, $params] = $this->buildLibraryFilter($user_id, $status, $search, $tag);

        // Nunca confiar em page/perPage vindos de fora sem validar: aqui viram
        // inteiros positivos antes de entrar direto na string do SQL (mesmo
        // padrão de LIMIT já usado em Activity::getFeedForUser).
        $perPage = max(1, (int) $perPage);
        $page = max(1, (int) $page);
        $offset = ($page - 1) * $perPage;
        $orderBy = self::LIBRARY_SORTS[$sort] ?? self::LIBRARY_SORTS['recent'];

        $sql = "SELECT g.*, ug.status, ug.platinum_at, ug.rating, ug.completion_date, ug.time_spent_hours
                FROM games g JOIN user_games ug ON g.id = ug.game_id
                WHERE $whereSql
                ORDER BY $orderBy
                LIMIT $perPage OFFSET $offset";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countGamesByUserId($user_id, $status = null, $search = null, $tag = null) {
        [$whereSql, $params] = $this->buildLibraryFilter($user_id, $status, $search, $tag);

        $sql = "SELECT COUNT(*) FROM games g JOIN user_games ug ON g.id = ug.game_id WHERE $whereSql";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    private function normalizeTags($tags) {
        $cleanTags = [];
        $seen = [];

        foreach ($tags as $tag) {
            $tag = trim(strip_tags((string) $tag));

            if ($tag === '') {
                continue;
            }

            $tag = preg_replace('/\s+/', ' ', $tag);

            if (function_exists('mb_substr')) {
                $tag = mb_substr($tag, 0, 50);
                $tagKey = function_exists('mb_strtolower') ? mb_strtolower($tag) : strtolower($tag);
            } else {
                $tag = substr($tag, 0, 50);
                $tagKey = strtolower($tag);
            }

            if (isset($seen[$tagKey])) {
                continue;
            }

            $seen[$tagKey] = true;
            $cleanTags[] = $tag;
        }

        return $cleanTags;
    }

    private function getOrCreateTagId($user_id, $tagName) {
        $sql = "INSERT INTO tags (user_id, name) VALUES (?, ?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id), name = VALUES(name)";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([$user_id, $tagName]);

        return $this->conn->lastInsertId();
    }

    public function saveTagsForGame($user_id, $game_id, $tags) {
        $cleanTags = $this->normalizeTags($tags);

        try {
            $this->conn->beginTransaction();

            $deleteSql = "DELETE FROM game_tags WHERE user_id = ? AND game_id = ?";
            $deleteStmt = $this->conn->prepare($deleteSql);
            $deleteStmt->execute([$user_id, $game_id]);

            if (!empty($cleanTags)) {
                $insertSql = "INSERT IGNORE INTO game_tags (user_id, game_id, tag_id) VALUES (?, ?, ?)";
                $insertStmt = $this->conn->prepare($insertSql);

                foreach ($cleanTags as $tagName) {
                    $tagId = $this->getOrCreateTagId($user_id, $tagName);
                    $insertStmt->execute([$user_id, $game_id, $tagId]);
                }
            }

            $this->conn->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }

            error_log('Erro ao salvar tags do jogo: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Adiciona tags ao jogo sem apagar as que já existem (diferente de
     * saveTagsForGame, que substitui a lista inteira). Usado no formulário
     * de análise, onde o campo serve só para acrescentar novas tags.
     */
    public function addTagsForGame($user_id, $game_id, $tags) {
        $cleanTags = $this->normalizeTags($tags);

        if (empty($cleanTags)) {
            return true;
        }

        try {
            $this->conn->beginTransaction();

            $insertSql = "INSERT IGNORE INTO game_tags (user_id, game_id, tag_id) VALUES (?, ?, ?)";
            $insertStmt = $this->conn->prepare($insertSql);

            foreach ($cleanTags as $tagName) {
                $tagId = $this->getOrCreateTagId($user_id, $tagName);
                $insertStmt->execute([$user_id, $game_id, $tagId]);
            }

            $this->conn->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }

            error_log('Erro ao adicionar tags do jogo: ' . $e->getMessage());
            return false;
        }
    }

    public function deleteSavedTagsForGame($user_id, $game_id) {
        try {
            $this->conn->beginTransaction();

            $tagsSql = "SELECT DISTINCT tag_id
                FROM game_tags
                WHERE user_id = ? AND game_id = ?";
            $tagsStmt = $this->conn->prepare($tagsSql);
            $tagsStmt->execute([$user_id, $game_id]);
            $tagIds = $tagsStmt->fetchAll(PDO::FETCH_COLUMN);

            $deleteLinksSql = "DELETE FROM game_tags WHERE user_id = ? AND game_id = ?";
            $deleteLinksStmt = $this->conn->prepare($deleteLinksSql);
            $deleteLinksStmt->execute([$user_id, $game_id]);

            if (!empty($tagIds)) {
                $cleanupSql = "DELETE FROM tags
                    WHERE user_id = ?
                        AND id IN (" . implode(',', array_fill(0, count($tagIds), '?')) . ")
                        AND NOT EXISTS (
                            SELECT 1
                            FROM game_tags
                            WHERE game_tags.tag_id = tags.id
                                AND game_tags.user_id = ?
                        )";
                $cleanupStmt = $this->conn->prepare($cleanupSql);
                $cleanupStmt->execute(array_merge([$user_id], $tagIds, [$user_id]));
            }

            $this->conn->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }

            error_log('Erro ao apagar tags salvas do jogo: ' . $e->getMessage());
            return false;
        }
    }

    public function deleteSavedTagForUser($user_id, $tag_id) {
        try {
            $this->conn->beginTransaction();

            $deleteLinksSql = "DELETE FROM game_tags WHERE user_id = ? AND tag_id = ?";
            $deleteLinksStmt = $this->conn->prepare($deleteLinksSql);
            $deleteLinksStmt->execute([$user_id, $tag_id]);

            $cleanupSql = "DELETE FROM tags
                WHERE id = ?
                    AND user_id = ?
                    AND NOT EXISTS (
                        SELECT 1
                        FROM game_tags
                        WHERE game_tags.tag_id = tags.id
                            AND game_tags.user_id = ?
                    )";
            $cleanupStmt = $this->conn->prepare($cleanupSql);
            $cleanupStmt->execute([$tag_id, $user_id, $user_id]);

            $this->conn->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }

            error_log('Erro ao apagar tag salva: ' . $e->getMessage());
            return false;
        }
    }

    public function getTagsForGame($user_id, $game_id) {
        $sql = "SELECT t.id, t.name
            FROM tags t
            INNER JOIN game_tags gt ON gt.tag_id = t.id
            WHERE gt.user_id = ? AND gt.game_id = ?
            ORDER BY t.name ASC";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([$user_id, $game_id]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function removeCustomTagFromGame($user_id, $game_id, $tag_id) {
        try {
            $this->conn->beginTransaction();

            $deleteLinkSql = "DELETE FROM game_tags WHERE user_id = ? AND game_id = ? AND tag_id = ?";
            $deleteLinkStmt = $this->conn->prepare($deleteLinkSql);
            $deleteLinkStmt->execute([$user_id, $game_id, $tag_id]);

            $cleanupSql = "DELETE FROM tags
                WHERE id = ?
                    AND user_id = ?
                    AND NOT EXISTS (
                        SELECT 1
                        FROM game_tags
                        WHERE tag_id = tags.id AND user_id = ?
                    )";
            $cleanupStmt = $this->conn->prepare($cleanupSql);
            $cleanupStmt->execute([$tag_id, $user_id, $user_id]);

            $this->conn->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }

            error_log('Erro ao remover tag personalizada: ' . $e->getMessage());
            return false;
        }
    }

    public function getUniqueTagsForUser($user_id) {
        $sql = "SELECT t.id, t.name, COUNT(DISTINCT gt.game_id) AS usage_count
            FROM tags t
            INNER JOIN game_tags gt ON gt.tag_id = t.id
            WHERE gt.user_id = ?
            GROUP BY t.id, t.name
            ORDER BY usage_count DESC, t.name ASC";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([$user_id]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function updateGameStatus($user_id, $game_id, $status, $rating, $completion_date = null, $time_spent_hours = null) {
        // Se o jogo deixar de estar Zerado, ele não pode continuar marcado como platinado.
        $sql = "UPDATE user_games
                SET status = ?, rating = ?, completion_date = ?, time_spent_hours = ?,
                    platinum_at = IF(? = 'Zerado', platinum_at, NULL)
                WHERE user_id = ? AND game_id = ?";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([$status, $rating, $completion_date, $time_spent_hours, $status, $user_id, $game_id]);

        // Com PDO::MYSQL_ATTR_FOUND_ROWS ligado, rowCount() aqui reflete quantas
        // linhas BATERAM no WHERE (não só quantas mudaram de valor). Se vier 0,
        // o game_id/user_id não corresponde a nenhuma linha em user_games.
        return $stmt->rowCount();
    }

    public function setPlatinum($user_id, $game_id, $platinum) {
        // Só permite (des)platinar jogos que já estão marcados como Zerado.
        $sql = "UPDATE user_games
                SET platinum_at = ?
                WHERE user_id = ? AND game_id = ? AND status = 'Zerado'";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([$platinum ? date('Y-m-d H:i:s') : null, $user_id, $game_id]);
        return $stmt->rowCount();
    }

    public function deleteGameFromUser($user_id, $game_id) {
        // Saiu da biblioteca => sai do Top 5 também
        $top = $this->conn->prepare("DELETE FROM user_top_games WHERE user_id = ? AND game_id = ?");
        $top->execute([$user_id, $game_id]);

        $sql = "DELETE FROM user_games WHERE user_id = ? AND game_id = ?";
        $stmt = $this->conn->prepare($sql);
        return $stmt->execute([$user_id, $game_id]);
    }

    public function getUserGameInfo($user_id, $game_id) {
        $sql = "SELECT g.id, g.external_id, g.title, g.cover_image, g.description, ug.status, ug.platinum_at, ug.rating, ug.review, ug.completion_date, ug.time_spent_hours 
            FROM games g 
            JOIN user_games ug ON g.id = ug.game_id 
            WHERE ug.user_id = ? AND g.id = ?";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([$user_id, $game_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function updateReviewWithCompletionData($review, $completion_date, $time_spent_hours, $user_id, $game_id) {
        $sql = "UPDATE user_games SET review = ?, completion_date = ?, time_spent_hours = ? WHERE user_id = ? AND game_id = ?";
        $stmt = $this->conn->prepare($sql);
        return $stmt->execute([$review, $completion_date, $time_spent_hours, $user_id, $game_id]);
    }

    public function updateGameDescription($game_id, $description) {
        $sql = "UPDATE games SET description = ? WHERE id = ?";
        $stmt = $this->conn->prepare($sql);
        return $stmt->execute([$description, $game_id]);
    }

    public function updateReview($review, $user_id, $game_id) {
        $sql = "UPDATE user_games SET review = ? WHERE user_id = ? AND game_id = ?";
        $stmt = $this->conn->prepare($sql);
        return $stmt->execute([$review, $user_id, $game_id]);
    }

    // ---------- Página pública do jogo ----------

    /** Números do jogo no site: bibliotecas, nota média e quantos em cada status. */
    public function getCommunityStats($game_id) {
        $stmt = $this->conn->prepare("SELECT
                COUNT(*) AS owners,
                AVG(rating) AS avg_rating,
                COUNT(rating) AS rating_count,
                SUM(platinum_at IS NOT NULL) AS platinum_count,
                AVG(CASE WHEN status = 'Zerado' THEN time_spent_hours END) AS avg_hours
            FROM user_games WHERE game_id = ?");
        $stmt->execute([$game_id]);
        $stats = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $byStatus = $this->conn->prepare("SELECT status, COUNT(*) AS total FROM user_games
            WHERE game_id = ? AND status IS NOT NULL GROUP BY status");
        $byStatus->execute([$game_id]);
        $stats['by_status'] = $byStatus->fetchAll(PDO::FETCH_KEY_PAIR);

        $dist = $this->conn->prepare("SELECT rating, COUNT(*) FROM user_games
            WHERE game_id = ? AND rating BETWEEN 1 AND 5 GROUP BY rating");
        $dist->execute([$game_id]);
        $stats['rating_distribution'] = $dist->fetchAll(PDO::FETCH_KEY_PAIR);

        return $stats;
    }

    /** Pessoas que o visitante segue e que têm o jogo na biblioteca. */
    public function getFollowedPlayers($viewer_id, $game_id, $limit = 12) {
        $limit = max(1, (int) $limit);
        $stmt = $this->conn->prepare("SELECT u.id, u.username, u.display_name, u.avatar,
                ug.status, ug.rating, ug.platinum_at, (ug.review IS NOT NULL AND ug.review <> '') AS has_review
            FROM user_follows f
            JOIN users u ON u.id = f.following_id
            JOIN user_games ug ON ug.user_id = u.id AND ug.game_id = ?
            WHERE f.follower_id = ?
            ORDER BY ug.rating IS NULL, ug.rating DESC, u.username ASC
            LIMIT $limit");
        $stmt->execute([$game_id, $viewer_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Análises publicadas do jogo (mais recentes primeiro), com o número de comentários. */
    public function getReviewsForGame($game_id, $limit = 20) {
        $limit = max(1, (int) $limit);
        $stmt = $this->conn->prepare("SELECT u.id AS user_id, u.username, u.display_name, u.avatar,
                ug.rating, ug.status, ug.platinum_at, ug.time_spent_hours,
                LEFT(ug.review, 700) AS review_excerpt, CHAR_LENGTH(ug.review) AS review_length,
                (SELECT COUNT(*) FROM review_comments rc
                  WHERE rc.target_user_id = ug.user_id AND rc.game_id = ug.game_id AND rc.removed_at IS NULL) AS comment_count
            FROM user_games ug
            JOIN users u ON u.id = ug.user_id
            WHERE ug.game_id = ? AND ug.review IS NOT NULL AND TRIM(ug.review) <> ''
            ORDER BY ug.id DESC
            LIMIT $limit");
        $stmt->execute([$game_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Biblioteca inteira para exportar (CSV), com as tags de cada jogo. */
    public function getLibraryForExport($user_id) {
        $stmt = $this->conn->prepare("SELECT g.title, g.release_date, g.genre, ug.status, ug.rating,
                ug.platinum_at, ug.completion_date, ug.time_spent_hours, ug.review,
                (SELECT GROUP_CONCAT(t.name ORDER BY t.name SEPARATOR ', ')
                   FROM game_tags gt JOIN tags t ON t.id = gt.tag_id
                  WHERE gt.user_id = ug.user_id AND gt.game_id = ug.game_id) AS tags
            FROM user_games ug JOIN games g ON g.id = ug.game_id
            WHERE ug.user_id = ?
            ORDER BY g.title ASC");
        $stmt->execute([$user_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Jogos com status "Jogando", do mais recente para o mais antigo.
     * "since" = última vez que o status virou Jogando no feed (null se não houver registro).
     */
    public function getPlayingGames($user_id, $limit = 4) {
        $stmt = $this->conn->prepare("
            SELECT g.id, g.title, g.cover_image,
                   (SELECT MAX(ua.created_at) FROM user_activity ua
                     WHERE ua.user_id = ug.user_id AND ua.game_id = ug.game_id
                       AND ua.type = 'status_changed' AND ua.extra = 'Jogando') AS since
            FROM user_games ug JOIN games g ON g.id = ug.game_id
            WHERE ug.user_id = ? AND ug.status = 'Jogando'
            ORDER BY since DESC, ug.id DESC
            LIMIT ?");
        $stmt->bindValue(1, (int) $user_id, PDO::PARAM_INT);
        $stmt->bindValue(2, (int) $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getRecentGamesByUserId($user_id, $limit = 5) {
        $sql = "SELECT g.*, ug.status, ug.rating, ug.platinum_at FROM games g JOIN user_games ug ON g.id = ug.game_id WHERE ug.user_id = ? ORDER BY ug.id DESC LIMIT ?";
        $stmt = $this->conn->prepare($sql);
        $stmt->bindValue(1, $user_id, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    /** Páginas em HTTPS bloqueiam imagens http://, então sobe o protocolo. */
    public function normalizeCover($cover) {
        return empty($cover) ? null : preg_replace('#^http://(?!localhost|127\.)#i', 'https://', $cover);
    }

    /**
     * Top 5 do usuário: sempre um array de 5 posições (índice 0 = rank #1),
     * cada uma com ['id','title','cover'] ou null se o slot está vazio.
     */
    public function getTopGames($user_id) {
        $slots = array_fill(0, self::TOP_GAMES_SIZE, null);

        $stmt = $this->conn->prepare("SELECT t.position, g.id, g.title, g.cover_image, ug.platinum_at
            FROM user_top_games t
            JOIN games g ON g.id = t.game_id
            LEFT JOIN user_games ug ON ug.user_id = t.user_id AND ug.game_id = t.game_id
            WHERE t.user_id = ?
            ORDER BY t.position ASC");
        $stmt->execute([$user_id]);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $index = (int) $row['position'] - 1;
            if ($index < 0 || $index >= self::TOP_GAMES_SIZE) {
                continue;
            }
            $slots[$index] = [
                'id'    => (int) $row['id'],
                'title' => $row['title'],
                'cover' => $this->normalizeCover($row['cover_image']),
                'platinum' => !empty($row['platinum_at']),
            ];
        }

        return $slots;
    }

    /**
     * Substitui o Top 5 inteiro. $slots: 5 itens (id de jogo ou null); índice 0 = rank #1.
     * Só aceita jogos que estão na biblioteca do usuário e sem repetição.
     * Retorna null em caso de sucesso, ou a mensagem de erro.
     */
    public function saveTopGames($user_id, array $slots) {
        if (count($slots) !== self::TOP_GAMES_SIZE) {
            return 'Dados inválidos';
        }

        $ids = array_values(array_filter($slots, fn($v) => $v !== null));
        if (count($ids) !== count(array_unique($ids))) {
            return 'O mesmo jogo não pode aparecer duas vezes no Top 5.';
        }

        if (!empty($ids)) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $check = $this->conn->prepare("SELECT COUNT(*) FROM user_games WHERE user_id = ? AND game_id IN ($placeholders)");
            $check->execute(array_merge([$user_id], $ids));
            if ((int) $check->fetchColumn() !== count($ids)) {
                return 'Só é possível adicionar jogos da sua biblioteca.';
            }
        }

        try {
            $this->conn->beginTransaction();

            $del = $this->conn->prepare("DELETE FROM user_top_games WHERE user_id = ?");
            $del->execute([$user_id]);

            $ins = $this->conn->prepare("INSERT INTO user_top_games (user_id, game_id, position) VALUES (?, ?, ?)");
            foreach (array_values($slots) as $index => $gameId) {
                if ($gameId !== null) {
                    $ins->execute([$user_id, $gameId, $index + 1]);
                }
            }

            $this->conn->commit();
            return null;
        } catch (\Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            error_log('Erro ao salvar Top 5: ' . $e->getMessage());
            return 'Não foi possível salvar o Top 5.';
        }
    }
}
?>