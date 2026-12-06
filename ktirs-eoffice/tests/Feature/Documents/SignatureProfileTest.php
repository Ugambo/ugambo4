<?php

namespace Tests\Feature\Documents;

use App\Support\DemoSignature;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class SignatureProfileTest extends DocumentTestCase
{
    public function test_user_can_upload_a_signature_photo_and_white_is_removed(): void
    {
        // A dark scribble on an opaque white background, as from a phone photo
        $img = imagecreatetruecolor(400, 150);
        imagefill($img, 0, 0, imagecolorallocate($img, 250, 250, 250));
        imagesetthickness($img, 4);
        imageline($img, 20, 100, 380, 40, imagecolorallocate($img, 10, 10, 40));
        ob_start();
        imagejpeg($img);
        $jpeg = ob_get_clean();

        $file = UploadedFile::fake()->createWithContent('sig.jpg', $jpeg);
        $this->actingAs($this->staffA)->post(route('profile.signature.update'), ['signature_file' => $file])
            ->assertSessionHasNoErrors()->assertRedirect();

        $user = $this->staffA->fresh();
        $this->assertTrue($user->hasSignature());
        $png = Storage::disk('local')->get($user->signature_path);
        $out = imagecreatefromstring($png);
        $corner = imagecolorat($out, 0, 0);
        $this->assertSame(127, ($corner >> 24) & 0x7F, 'background made transparent');

        $this->actingAs($this->staffA)->get(route('profile.signature.show'))->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_drawn_signature_is_accepted(): void
    {
        $data = 'data:image/png;base64,'.base64_encode(DemoSignature::png('Staff A'));
        $this->actingAs($this->staffA)->post(route('profile.signature.update'), ['signature_data' => $data])->assertSessionHasNoErrors();
        $this->assertTrue($this->staffA->fresh()->hasSignature());
    }

    public function test_blank_or_bad_signatures_are_refused(): void
    {
        $blank = imagecreatetruecolor(300, 100);
        imagesavealpha($blank, true);
        imagefill($blank, 0, 0, imagecolorallocatealpha($blank, 0, 0, 0, 127));
        ob_start();
        imagepng($blank);
        $data = 'data:image/png;base64,'.base64_encode(ob_get_clean());

        $this->actingAs($this->staffA)->post(route('profile.signature.update'), ['signature_data' => $data])->assertSessionHasErrors('signature_data');
        $this->actingAs($this->staffA)->post(route('profile.signature.update'), ['signature_data' => 'data:text/html;base64,PHNjcmlwdD4='])->assertSessionHasErrors('signature_data');
        $this->actingAs($this->staffA)->post(route('profile.signature.update'), ['signature_file' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('signature_file');
        $this->assertFalse($this->staffA->fresh()->hasSignature());
    }

    public function test_others_cannot_see_your_signature(): void
    {
        // The route only ever serves the signed-in user's own image
        $this->actingAs($this->staffA)->get(route('profile.signature.show'))->assertNotFound();
    }

    public function test_setting_a_pin_needs_the_password_and_rejects_weak_pins(): void
    {
        $this->actingAs($this->staffA)->put(route('profile.pin.update'), ['current_password' => 'wrong', 'pin' => '482913', 'pin_confirmation' => '482913'])
            ->assertSessionHasErrors('current_password');
        foreach (['111111', '123456', '987654'] as $weak) {
            $this->actingAs($this->staffA)->put(route('profile.pin.update'), ['current_password' => 'Password123', 'pin' => $weak, 'pin_confirmation' => $weak])
                ->assertSessionHasErrors('pin');
        }
        $this->actingAs($this->staffA)->put(route('profile.pin.update'), ['current_password' => 'Password123', 'pin' => '48291', 'pin_confirmation' => '48291'])
            ->assertSessionHasErrors('pin');

        $this->actingAs($this->staffA)->put(route('profile.pin.update'), ['current_password' => 'Password123', 'pin' => '482913', 'pin_confirmation' => '482913'])
            ->assertSessionHasNoErrors();
        $user = $this->staffA->fresh();
        $this->assertTrue(Hash::check('482913', $user->signing_pin));
        $this->assertNotNull($user->pin_set_at);
        $this->assertDatabaseHas('activity_log', ['causer_id' => $user->id, 'description' => 'Set signing PIN']);
    }

    public function test_profile_page_shows_signature_section(): void
    {
        $this->actingAs($this->dirA)->get(route('profile.edit'))->assertOk()->assertSee('Signature and signing PIN')->assertSee('Save drawn signature');
    }
}
