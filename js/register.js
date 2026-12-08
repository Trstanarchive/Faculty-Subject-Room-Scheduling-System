// Faculty sign up page
const fullName  = document.getElementById('fullName');
const emailEl   = document.getElementById('email');
const passEl    = document.getElementById('password');
const confirmEl = document.getElementById('confirm');
const signupBtn = document.getElementById('signupBtn');
const msg       = document.getElementById('signupMessage');

function showMessage(text, ok = false) {
    msg.textContent = text;
    msg.style.color = ok ? '#5ad08a' : '#ff6b6b';
}

async function signUp() {
    const body = {
        full_name: fullName.value.trim(),
        email: emailEl.value.trim(),
        password: passEl.value,
    };
    if (!body.full_name || !body.email || !body.password) return showMessage('Please fill in every field.');
    if (body.password.length < 8) return showMessage('Password must be at least 8 characters.');
    if (body.password !== confirmEl.value) return showMessage('The passwords do not match.');

    signupBtn.disabled = true;
    try {
        const res  = await fetch('api/register.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(body),
        });
        const data = await res.json();
        if (data.success) {
            showMessage('Account created! Redirecting...', true);
            window.location.href = data.redirect;
        } else {
            showMessage(data.message);
        }
    } catch (err) {
        showMessage('Unable to connect. Please try again later.');
    } finally {
        signupBtn.disabled = false;
    }
}

signupBtn.addEventListener('click', signUp);
[fullName, emailEl, passEl, confirmEl].forEach(el =>
    el.addEventListener('keydown', e => { if (e.key === 'Enter') signUp(); })
);

// Eye buttons: show or hide the password in the field they belong to
document.querySelectorAll('.pw-toggle').forEach(function (btn) {
    btn.addEventListener('click', function () {
        const input = document.getElementById(btn.dataset.target);
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.setAttribute('aria-pressed', String(show));
        btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        input.focus();
    });
});