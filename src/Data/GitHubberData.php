<?php

namespace Moof\FolioMarkdown\Data;

use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;

class GitHubberData extends Data
{
    public function __construct(
        public string $login,
        public string $id,
        public string $node_id,
        public string $avatar_url,
        public string|Optional|null $gravatar_id,
        public string $url,
        public string $html_url,
        public string $followers_url,
        public string $following_url,
        public string $gists_url,
        public string $starred_url,
        public string $subscriptions_url,
        public string $organizations_url,
        public string $repos_url,
        public string $events_url,
        public string $received_events_url,
        public string $type,
        public string|Optional|null $site_admin,
        public string $name,
        public string|Optional|null $company,
        public string|Optional|null $blog,
        public string|Optional|null $location,
        public string|Optional|null $email,
        public string|Optional|null $hireable,
        public string|Optional|null $bio,
        public string|Optional|null $twitter_username,
        public string $public_repos,
        public string $public_gists,
        public string $followers,
        public string $following,
        public string $created_at,
        public string $updated_at,
    ) {}
}
