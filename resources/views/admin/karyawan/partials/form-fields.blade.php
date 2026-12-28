<div class="employee-form-grid">
                <label class="employee-input-group">
                    <span>Nama Lengkap <b>*</b></span>
                    <input type="text" name="nama" value="{{ old('nama') }}" placeholder="Masukkan nama lengkap" required maxlength="100">
                </label>
                <label class="employee-input-group">
                    <span>NIK <b>*</b></span>
                    <input type="text" name="nik" value="{{ old('nik') }}" placeholder="Masukkan 16 digit NIK" required inputmode="numeric" pattern="[0-9]{16}" maxlength="16">
                    <small>NIK harus 16 digit angka dan belum terdaftar.</small>
                </label>
                <label class="employee-input-group">
                    <span>Jenis Kelamin <b>*</b></span>
                    <select name="jenis_kelamin" required>
                        <option value="" disabled @selected(old('jenis_kelamin') === null)>Pilih jenis kelamin</option>
                        @foreach (['Laki-laki', 'Perempuan'] as $jenisKelamin)
                            <option value="{{ $jenisKelamin }}" @selected(old('jenis_kelamin') === $jenisKelamin)>{{ $jenisKelamin }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="employee-input-group">
                    <span>Jabatan</span>
                    <input type="text" name="jabatan" value="{{ old('jabatan') }}" placeholder="Contoh: Staf Administrasi" maxlength="100">
                </label>
                <label class="employee-input-group">
                    <span>Nomor Telepon</span>
                    <input type="tel" name="no_telp" value="{{ old('no_telp') }}" placeholder="Contoh: 081234567890" maxlength="20">
                </label>
                <label class="employee-input-group">
                    <span>Email <b>*</b></span>
                    <input type="email" name="email" value="{{ old('email') }}" placeholder="nama@email.com" required maxlength="150">
                </label>
                <label class="employee-input-group employee-input-group-full">
                    <span>Alamat Tempat Tinggal <b>*</b></span>
                    <textarea name="alamat" rows="3" placeholder="Masukkan alamat tempat tinggal" required maxlength="500">{{ old('alamat') }}</textarea>
                </label>
                <label class="employee-input-group">
                    <span>Peran</span>
                    <input type="text" value="Karyawan" disabled>
                    <small>Peran ditetapkan sebagai Karyawan untuk akun yang dibuat melalui menu ini.</small>
                </label>
                <label class="employee-input-group">
                    <span>Password <b>*</b></span>
                    <input type="password" name="password" placeholder="Minimal 8 karakter" required minlength="8" autocomplete="new-password">
                    <small>Password digunakan untuk login ke SIMPEKA.</small>
                </label>
            </div>
