<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Board;
use App\Models\Post;
use App\Models\User;
use App\Notifications\CommentNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class PublicUserDataTest extends TestCase
{
    use RefreshDatabase;

    private const PRIVATE_FIELDS = ['email', 'role', 'email_preferences'];

    private User $author;

    private Post $post;

    protected function setUp(): void
    {
        parent::setUp();

        $this->author = User::factory()->create(['email' => 'author@private.test', 'role' => User::ROLE_ADMIN]);
        $board = Board::factory()->create();
        // Without events: the slug check of Post uses RLIKE, which SQLite does not have.
        $this->post = Post::withoutEvents(fn (): Post => Post::factory()->create(['board_id' => $board->id, 'created_by' => $this->author->id]));
        $this->post->votes()->create(['user_id' => $this->author->id, 'board_id' => $board->id, 'created_by' => $this->author->id]);

        $comment = $this->post->comments()->create(['body' => 'Parent', 'user_id' => $this->author->id]);
        $this->post->comments()->create(['body' => 'Reply', 'user_id' => $this->author->id, 'parent_id' => $comment->id]);
    }

    public function test_comments_do_not_send_private_user_fields(): void
    {
        $response = $this->getJson(route('post.comments.index', $this->post))
            ->assertOk()
            ->assertJsonPath('0.user.name', $this->author->name)
            ->assertJsonPath('0.children.0.user.name', $this->author->name);

        foreach (self::PRIVATE_FIELDS as $field) {
            $response->assertJsonMissingPath("0.user.{$field}")
                ->assertJsonMissingPath("0.children.0.user.{$field}");
        }

        $this->assertNoEmail($response->getContent());
    }

    public function test_post_page_does_not_send_private_user_fields(): void
    {
        $response = $this->get(route('post.show', [$this->post->board, $this->post]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('post.creator.name', $this->author->name)
                ->missingAll($this->privateFieldsOf('post.creator', 'votes.0.user', 'comments.0.user')));

        $this->assertNoEmail($response->getContent());
    }

    public function test_signed_in_user_gets_only_their_own_email_and_role(): void
    {
        $user = User::factory()->create()->fresh();

        $response = $this->actingAs($user)
            ->get(route('post.show', [$this->post->board, $this->post]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('auth.user.email', $user->email)
                ->where('auth.user.role', User::ROLE_USER)
                ->missingAll($this->privateFieldsOf('post.creator', 'votes.0.user', 'comments.0.user')));

        $this->assertNoEmail($response->getContent());
    }

    public function test_admin_pages_still_get_the_fields_they_show(): void
    {
        $this->actingAs($this->author);

        $this->get(route('admin.users.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('users.data.0.email', $this->author->email)
                ->where('users.data.0.role', User::ROLE_ADMIN));

        $this->get(route('admin.feedbacks.show', $this->post))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('post.creator.role', User::ROLE_ADMIN));

        $this->getJson(route('admin.users.search', ['query' => 'author@private']))
            ->assertJsonPath('0.email', $this->author->email);
    }

    public function test_comment_email_does_not_contain_the_email_hash_of_the_author(): void
    {
        $mail = (new CommentNotification($this->post, $this->post->comments()->first()))->toMail(User::factory()->create());

        $this->assertNoEmail((string) $mail->render());
    }

    /**
     * @return array<int, string>
     */
    private function privateFieldsOf(string ...$users): array
    {
        return collect($users)->crossJoin(self::PRIVATE_FIELDS)->map(fn (array $path): string => implode('.', $path))->all();
    }

    private function assertNoEmail(string $content): void
    {
        $this->assertStringNotContainsString($this->author->email, $content);
        $this->assertStringNotContainsString(md5($this->author->email), $content);
    }
}
