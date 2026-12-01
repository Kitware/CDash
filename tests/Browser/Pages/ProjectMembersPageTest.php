<?php

namespace Tests\Browser\Pages;

use App\Enums\ProjectRole;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Carbon;
use Laravel\Dusk\Browser;
use Tests\BrowserTestCase;
use Tests\Traits\CreatesProjects;

class ProjectMembersPageTest extends BrowserTestCase
{
    use CreatesProjects;

    private Project $project;

    /**
     * @var array<User>
     */
    private array $users = [];

    public function setUp(): void
    {
        parent::setUp();

        $this->project = $this->makePublicProject();
    }

    public function tearDown(): void
    {
        $this->project->delete();

        foreach ($this->users as $users) {
            $users->delete();
        }
        $this->users = [];

        parent::tearDown();
    }

    private function addUserToProject(bool $admin = false): User
    {
        $user = User::factory()->create();
        $this->users[] = $user;

        $this->project->users()->attach($user->id, [
            'role' => $admin ? ProjectRole::ADMINISTRATOR : ProjectRole::USER,
        ]);

        return $user;
    }

    private function assertNotProjectMember(User $user): void
    {
        self::assertTrue($user->refresh()->exists());
        self::assertNotContains($user->id, $this->project->users()->pluck('id'));
    }

    public function testGlobalAdminsCanSeeInviteMembersButton(): void
    {
        $this->users['admin'] = User::factory()->adminUser()->create();

        $this->browse(function (Browser $browser): void {
            $browser->loginAs($this->users['admin'])
                ->visit("/projects/{$this->project->id}/members")
                ->whenAvailable('@project-members-page', function (Browser $browser): void {
                    $browser->assertVisible('@invite-members-button');
                });
        });
    }

    public function testProjectAdminsCanSeeInviteMembersButton(): void
    {
        $this->users['normal'] = User::factory()->create();

        $this->project
            ->users()
            ->attach($this->users['normal']->id, [
                'emailtype' => 0,
                'emailcategory' => 0,
                'emailsuccess' => true,
                'emailmissingsites' => true,
                'role' => ProjectRole::ADMINISTRATOR,
            ]);

        $this->browse(function (Browser $browser): void {
            $browser->loginAs($this->users['normal'])
                ->visit("/projects/{$this->project->id}/members")
                ->whenAvailable('@project-members-page', function (Browser $browser): void {
                    $browser->assertVisible('@invite-members-button');
                });
        });
    }

    public function testProjectUsersCannotSeeInviteMembersButton(): void
    {
        $this->users['normal'] = User::factory()->create();

        $this->project
            ->users()
            ->attach($this->users['normal']->id, [
                'emailtype' => 0,
                'emailcategory' => 0,
                'emailsuccess' => true,
                'emailmissingsites' => true,
                'role' => ProjectRole::USER,
            ]);

        $this->browse(function (Browser $browser): void {
            $browser->loginAs($this->users['normal'])
                ->visit("/projects/{$this->project->id}/members")
                ->whenAvailable('@project-members-page', function (Browser $browser): void {
                    $browser->assertMissing('@invite-members-button');
                });
        });
    }

    public function testInviteMembersButtonDoesNotAppearWhenSignedOut(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->visit("/projects/{$this->project->id}/members")
                ->whenAvailable('@project-members-page', function (Browser $browser): void {
                    $browser->assertMissing('@invite-members-button');
                });
        });
    }

    public function testGlobalAdminsCanSeeInvitationsTable(): void
    {
        $this->users['admin'] = User::factory()->adminUser()->create();

        $this->browse(function (Browser $browser): void {
            $browser->loginAs($this->users['admin'])
                ->visit("/projects/{$this->project->id}/members")
                ->whenAvailable('@project-members-page', function (Browser $browser): void {
                    $browser->waitFor('@invitations-table')
                        ->assertVisible('@invitations-table');
                });
        });
    }

    public function testProjectAdminsCanSeeInvitationsTable(): void
    {
        $this->users['normal'] = User::factory()->create();

        $this->project
            ->users()
            ->attach($this->users['normal']->id, [
                'emailtype' => 0,
                'emailcategory' => 0,
                'emailsuccess' => true,
                'emailmissingsites' => true,
                'role' => ProjectRole::ADMINISTRATOR,
            ]);

        $this->browse(function (Browser $browser): void {
            $browser->loginAs($this->users['normal'])
                ->visit("/projects/{$this->project->id}/members")
                ->whenAvailable('@project-members-page', function (Browser $browser): void {
                    $browser->waitFor('@invitations-table')
                        ->assertVisible('@invitations-table');
                });
        });
    }

    public function testProjectMembersCannotSeeInvitationsTable(): void
    {
        $this->users['normal'] = User::factory()->create();

        $this->project
            ->users()
            ->attach($this->users['normal']->id, [
                'emailtype' => 0,
                'emailcategory' => 0,
                'emailsuccess' => true,
                'emailmissingsites' => true,
                'role' => ProjectRole::USER,
            ]);

        $this->browse(function (Browser $browser): void {
            $browser->loginAs($this->users['normal'])
                ->visit("/projects/{$this->project->id}/members")
                ->whenAvailable('@project-members-page', function (Browser $browser): void {
                    $browser->assertMissing('@invitations-table');
                });
        });
    }

    public function testInvitationsTableDoesNotAppearWhenSignedOut(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->visit("/projects/{$this->project->id}/members")
                ->whenAvailable('@project-members-page', function (Browser $browser): void {
                    $browser->assertMissing('@invitations-table');
                });
        });
    }

    public function testFullInvitationWorkflow(): void
    {
        $this->users['admin'] = User::factory()->adminUser()->create();

        $fakeEmail = fake()->unique()->email();

        $this->browse(function (Browser $browser) use ($fakeEmail): void {
            $browser->loginAs($this->users['admin'])
                ->visit("/projects/{$this->project->id}/members")
                ->waitFor('@project-members-page')
                ->assertCount('@invitations-table-row', 0)
                ->click('@invite-members-button')
                ->waitFor('@invite-members-modal')
                ->assertInputValue('@invite-members-modal-email', '')
                ->type('@invite-members-modal-email', $fakeEmail)
                ->click('@invite-members-modal-cancel-button')
                ->assertCount('@invitations-table-row', 0)
                ->click('@invite-members-button')
                ->assertInputValue('@invite-members-modal-email', $fakeEmail)
                ->click('@invite-members-modal-invite-button')
                ->waitFor('@invitations-table-row')
                ->assertCount('@invitations-table-row', 1)
                ->assertSeeIn('@invitations-table-row', $fakeEmail)
                ->assertSeeIn('@invitations-table-row', $this->users['admin']->firstname)
                ->assertSeeIn('@invitations-table-row', $this->users['admin']->lastname)
                ->refresh()
                ->waitFor('@invitations-table-row')
                ->assertCount('@invitations-table-row', 1)
                ->assertSeeIn('@invitations-table-row', $fakeEmail)
                ->assertSeeIn('@invitations-table-row', $this->users['admin']->firstname)
                ->assertSeeIn('@invitations-table-row', $this->users['admin']->lastname)
                ->click('@invitations-table-row @revoke-invitation-button')
                ->waitUntilMissing('@invitations-table-row')
                ->assertCount('@invitations-table-row', 0)
                ->refresh()
                ->waitFor('@invitations-table')
                ->waitUntilMissing('@invitations-table-row')
                ->assertCount('@invitations-table-row', 0)
            ;
        });
    }

    public function testInvitationTablePagination(): void
    {
        $this->users['admin'] = User::factory()->adminUser()->create();

        $email = '';
        for ($i = 0; $i < 120; $i++) {
            $email = fake()->unique()->email();  // We store the oldest email to make the following assertions less flaky...
            $this->project->invitations()->create([
                'email' => $email,
                'invited_by_id' => $this->users['admin']->id,
                'role' => ProjectRole::USER,
                'invitation_timestamp' => Carbon::now(),
            ]);
        }

        $this->browse(function (Browser $browser) use ($email): void {
            $browser->loginAs($this->users['admin'])
                ->visit("/projects/{$this->project->id}/members")
                ->whenAvailable('@invitations-table', function (Browser $browser) use ($email): void {
                    $browser->waitForText($email)
                        ->assertCount('@invitations-table-row', 120);
                });
        });
    }

    public function testProjectAdminsCannotChangeOwnRole(): void
    {
        $this->users['normal'] = User::factory()->create();

        $this->project
            ->users()
            ->attach($this->users['normal']->id, [
                'emailtype' => 0,
                'emailcategory' => 0,
                'emailsuccess' => true,
                'emailmissingsites' => true,
                'role' => ProjectRole::ADMINISTRATOR,
            ]);

        $this->browse(function (Browser $browser): void {
            $browser->loginAs($this->users['normal'])
                ->visit("/projects/{$this->project->id}/members")
                ->whenAvailable('@members-table-row', function (Browser $browser): void {
                    $browser->assertVisible('@role-text')
                        ->assertMissing('@role-select');
                });
        });
    }

    public function testAdminsCanChangeUserRole(): void
    {
        $this->users['admin'] = User::factory()->adminUser()->create();
        $this->users['normal'] = User::factory()->create();

        $this->project
            ->users()
            ->attach($this->users['normal']->id, [
                'emailtype' => 0,
                'emailcategory' => 0,
                'emailsuccess' => true,
                'emailmissingsites' => true,
                'role' => ProjectRole::USER,
            ]);

        self::assertNotContains($this->users['normal']->id, $this->project->administrators()->pluck('id'));

        $this->browse(function (Browser $browser): void {
            $browser->loginAs($this->users['admin'])
                ->visit("/projects/{$this->project->id}/members")
                ->whenAvailable('@members-table-row', function (Browser $browser): void {
                    $browser->assertVisible('@role-select')
                        ->assertMissing('@role-text')
                        ->assertSelected('@role-select', 'USER')
                        ->select('@role-select', 'ADMINISTRATOR')
                        // The page doesn't show when the change is saved, so reloading too early shows the old role.
                        ->waitUsing(
                            5,
                            100,
                            fn (): bool => $this->project->administrators()->whereKey($this->users['normal']->id)->exists(),
                            'Waited %s seconds for the new role to be saved.',
                        )
                        ->refresh()
                        ->waitFor('@role-select')
                        ->assertMissing('@role-text')
                        ->assertSelected('@role-select', 'ADMINISTRATOR')
                    ;
                });
        });

        self::assertContains($this->users['normal']->id, $this->project->administrators()->pluck('id'));
    }

    public function testBasicUsersCannotChangeUserRole(): void
    {
        $this->users['normal1'] = User::factory()->create();
        $this->users['normal2'] = User::factory()->create();

        $this->project
            ->users()
            ->attach($this->users['normal1']->id, [
                'emailtype' => 0,
                'emailcategory' => 0,
                'emailsuccess' => true,
                'emailmissingsites' => true,
                'role' => ProjectRole::USER,
            ]);

        $this->project
            ->users()
            ->attach($this->users['normal2']->id, [
                'emailtype' => 0,
                'emailcategory' => 0,
                'emailsuccess' => true,
                'emailmissingsites' => true,
                'role' => ProjectRole::USER,
            ]);

        $this->browse(function (Browser $browser): void {
            $browser->loginAs($this->users['normal1'])
                ->visit("/projects/{$this->project->id}/members")
                ->whenAvailable('@members-table-row', function (Browser $browser): void {
                    $browser->assertMissing('@role-select')
                        ->assertVisible('@role-text');
                });
        });
    }

    public function testNonMembersCannotChangeUserRole(): void
    {
        $this->users['normal1'] = User::factory()->create();
        $this->users['normal2'] = User::factory()->create();

        $this->project
            ->users()
            ->attach($this->users['normal2']->id, [
                'emailtype' => 0,
                'emailcategory' => 0,
                'emailsuccess' => true,
                'emailmissingsites' => true,
                'role' => ProjectRole::USER,
            ]);

        $this->browse(function (Browser $browser): void {
            $browser->loginAs($this->users['normal1'])
                ->visit("/projects/{$this->project->id}/members")
                ->whenAvailable('@members-table-row', function (Browser $browser): void {
                    $browser->assertMissing('@role-select')
                        ->assertVisible('@role-text');
                });
        });
    }

    public function testMembersListPagination(): void
    {
        for ($i = 0; $i < 120; $i++) {
            $this->users[$i] = User::factory()->create();
            $this->project
                ->users()
                ->attach($this->users[$i]->id, [
                    'emailtype' => 0,
                    'emailcategory' => 0,
                    'emailsuccess' => true,
                    'emailmissingsites' => true,
                    'role' => ProjectRole::USER,
                ]);
        }

        $this->browse(function (Browser $browser): void {
            $browser->visit("/projects/{$this->project->id}/members")
                ->whenAvailable('@members-table', function (Browser $browser): void {
                    // Make sure the pagination has completed before making assertions about the count
                    $browser->waitForText($this->users[119]->firstname . ' ' . $this->users[119]->lastname)
                        ->waitForText($this->users[50]->firstname . ' ' . $this->users[50]->lastname)
                        ->waitForText($this->users[0]->firstname . ' ' . $this->users[0]->lastname)
                        ->assertCount('@members-table-row', 120);
                });
        });
    }

    public function testHandlesMisformattedEmail(): void
    {
        $this->users['admin'] = User::factory()->adminUser()->create();

        $fakeEmail = fake()->unique()->email();

        $this->browse(function (Browser $browser) use ($fakeEmail): void {
            $browser->loginAs($this->users['admin'])
                ->visit("/projects/{$this->project->id}/members")
                ->waitFor('@project-members-page')
                ->click('@invite-members-button')
                ->waitFor('@invite-members-modal')
                ->type('@invite-members-modal-email', 'abc')
                ->assertMissing('@invite-members-modal-error-text')
                ->click('@invite-members-modal-invite-button')
                ->waitForTextIn('@invite-members-modal-error-text', 'The email must be a valid email address.')
                ->clear('@invite-members-modal-email')
                ->type('@invite-members-modal-email', $fakeEmail)
                ->click('@invite-members-modal-invite-button')
                ->waitUntilMissing('@invite-members-modal')
                ->waitFor('@invitations-table-row')
                ->assertCount('@invitations-table-row', 1)
                ->assertSeeIn('@invitations-table-row', $fakeEmail)
                ->assertSeeIn('@invitations-table-row', $this->users['admin']->firstname)
                ->assertSeeIn('@invitations-table-row', $this->users['admin']->lastname)
            ;
        });
    }

    public function testDeleteRegularProjectMember(): void
    {
        $this->users['admin'] = User::factory()->adminUser()->create();
        $userToDelete = $this->addUserToProject();

        $this->browse(function (Browser $browser): void {
            $browser->loginAs($this->users['admin'])
                ->visit("/projects/{$this->project->id}/members")
                ->whenAvailable('@members-table-row', function (Browser $browser): void {
                    $browser->assertVisible('@remove-user-button')
                        ->click('@remove-user-button')
                        ->waitUntilMissing('@remove-user-button');
                });
        });

        $this->assertNotProjectMember($userToDelete);
    }

    public function testDeleteAdminProjectMember(): void
    {
        $this->users['admin'] = User::factory()->adminUser()->create();
        $userToDelete = $this->addUserToProject(true);

        $this->browse(function (Browser $browser): void {
            $browser->loginAs($this->users['admin'])
                ->visit("/projects/{$this->project->id}/members")
                ->whenAvailable('@members-table-row', function (Browser $browser): void {
                    $browser->assertVisible('@remove-user-button')
                        ->click('@remove-user-button')
                        ->waitUntilMissing('@remove-user-button');
                });
        });

        $this->assertNotProjectMember($userToDelete);
    }

    public function testRegularUsersDontSeeDeleteButton(): void
    {
        $user = $this->addUserToProject();

        $this->browse(function (Browser $browser) use ($user): void {
            $browser->loginAs($user)
                ->visit("/projects/{$this->project->id}/members")
                ->whenAvailable('@members-table-row', function (Browser $browser): void {
                    $browser->assertMissing('@remove-user-button');
                });
        });
    }

    public function testCannotDeleteSelf(): void
    {
        $user = $this->addUserToProject(true);

        $this->browse(function (Browser $browser) use ($user): void {
            $browser->loginAs($user)
                ->visit("/projects/{$this->project->id}/members")
                ->whenAvailable('@members-table-row', function (Browser $browser): void {
                    $browser->assertMissing('@remove-user-button');
                });
        });
    }

    public function testJoinLeaveWorkflow(): void
    {
        $user = User::factory()->create();
        $this->users[] = $user;

        self::assertEmpty($this->project->users()->get());

        // Logging in again while the reloaded page's requests are still running can leave the
        // browser logged out, so the whole workflow uses one session.
        $this->browse(function (Browser $browser) use ($user): void {
            $browser->loginAs($user)
                ->visit("/projects/{$this->project->id}/members")
                ->waitFor('@join-project-button')
                ->assertMissing('@leave-project-button')
                ->waitForReload(fn (Browser $browser) => $browser->click('@join-project-button'))
                ->waitFor('@leave-project-button')
                ->assertMissing('@join-project-button')
            ;

            self::assertContains($user->id, $this->project->users()->pluck('id'));
            self::assertCount(1, $this->project->users()->get());

            $browser->assertMissing('@leave-project-modal')
                ->click('@leave-project-button')
                ->waitFor('@leave-project-modal')
                ->click('@leave-project-modal-cancel-button')
                ->waitUntilMissing('@leave-project-modal')
                ->assertVisible('@leave-project-button')
                ->click('@leave-project-button')
                ->waitForReload(fn (Browser $browser) => $browser->click('@leave-project-modal-button'))
                ->waitFor('@join-project-button')
            ;
        });

        self::assertEmpty($this->project->users()->get());
    }

    public function testAnonymousUserCannotSeeJoinButton(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->visit("/projects/{$this->project->id}/members")
                ->assertMissing('@join-project-button')
                ->assertMissing('@leave-project-button')
            ;
        });
    }
}
