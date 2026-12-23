<?php

namespace Tests\Unit;

use App\Models\Contact;
use App\Models\User;
use Tests\TestCase;

final class ContactEditAccessTest extends TestCase
{
    public function test_creator_can_edit_an_unassigned_contact(): void
    {
        $contact = new Contact([
            'created_by' => 4,
            'assigned_to' => null,
        ]);
        $creator = new User;
        $creator->id = 4;

        $this->assertTrue($contact->isCreatedOrAssignedTo($creator));
    }

    public function test_current_assignee_can_edit_even_when_someone_else_created_it(): void
    {
        $contact = new Contact([
            'created_by' => 4,
            'assigned_to' => 9,
        ]);
        $assignee = new User;
        $assignee->id = 9;

        $this->assertTrue($contact->isCreatedOrAssignedTo($assignee));
    }

    public function test_previous_assignee_cannot_edit_after_reassignment(): void
    {
        $contact = new Contact([
            'created_by' => 4,
            'assigned_to' => 9,
        ]);
        $previousAssignee = new User;
        $previousAssignee->id = 7;

        $this->assertFalse($contact->isCreatedOrAssignedTo($previousAssignee));
    }

    public function test_unrelated_user_cannot_edit_an_existing_unassigned_contact(): void
    {
        $contact = new Contact([
            'created_by' => null,
            'assigned_to' => null,
        ]);
        $user = new User;
        $user->id = 3;

        $this->assertFalse($contact->isCreatedOrAssignedTo($user));
    }

    public function test_assignee_can_edit_an_existing_contact_with_no_stored_creator(): void
    {
        $contact = new Contact([
            'created_by' => null,
            'assigned_to' => 9,
        ]);
        $assignee = new User;
        $assignee->id = 9;

        $this->assertTrue($contact->isCreatedOrAssignedTo($assignee));
    }
}
