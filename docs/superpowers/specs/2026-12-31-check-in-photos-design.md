# Photos of the visit on a check-in, and files larger than 2 MB

## Context
- **A photo with the check-in (REV-049).** Sales take a picture of the visit with a timestamp camera
  app. The check-in had no place for it.
- **Files over 2 MB were refused.** PHP takes 2 MB a file unless told otherwise, less than most phones'
  photos. The forms promise 5 MB for a receipt photo and 20 MB for a price list.
- **A changed check-in could not be saved.** Every document's edit page writes who changed it; the
  check-ins table had no column for it, and the save ended in an error page.

## Rules
- A check-in holds up to three photos, JPEG, PNG or WebP, from the camera or the phone's gallery.
- They are evidence: a saved photo is not removed or replaced. Later ones are added until there are
  three. Deleting the check-in deletes them.
- Each photo shows the time Central received it, next to the time stamped on the picture.
- Whoever may read check-ins sees the photos, from the list as well: a Manager only reads. They are
  kept on the private disk and open through a signed link, the right checked again.
- A photo is optional. The Business Rules switch "A new check-in needs a photo of the visit" makes it
  required on a new check-in; it is off until the Owner turns it on.
- The phone makes a photo smaller before it is sent, 1600 pixels on its longest side: about 0.4 MB in
  place of 5, and the stamp stays readable.

## Where
- Layer: `CheckInPhoto`, `CheckInPhotos` (the field, the column and what is kept), its controller and
  two migrations, wired in `SalespeopleModule`.
- `public/.user.ini` sets PHP's limits for the site: 20 MB a file, 24 MB a request, within the web
  server's 32 MB. It ships with the code and needs no change on the server. Livewire's own limit
  follows it.
- Base edits, named here: `CheckInResource::extend()` (a module adds fields and columns, as
  `CustomerResource` does with tabs), `PreferensiKey` and `BusinessRule` (the switch), and
  `SecurityHeaders`: `worker-src 'self' blob:`, because the upload field makes the photo smaller in a
  worker it starts from a blob. Scripts from elsewhere stay refused; the public site keeps its own
  stricter policy.

## Tests
`CheckInPhotoTest`: what is kept, the switch, what is refused, adding later, the list, who may open a
photo, and deletion. `UploadLimitTest`: PHP and Livewire take what the forms accept.
`CheckInLocationTest`: a saved visit can be changed. `SecurityHeadersTest`: the worker source.
