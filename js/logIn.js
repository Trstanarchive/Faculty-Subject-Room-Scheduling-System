// Login page (admin and faculty)
const emailInput = document.getElementById('email');
const passInput  = document.getElementById('password');
const loginBtn   = document.getElementById('logInbtn');
const msg        = document.getElementById('loginMessage');

function showMessage(text, ok = false) {
    msg.textContent = text;
    msg.style.color = ok ? '#5ad08a' : '#ff6b6b';
}

async function doLogin() {
    const email = emailInput.value.trim();
    const password = passInput.value;
    if (!email || !password) return showMessage('Please enter your email and password.');

    loginBtn.disabled = true;
    loginBtn.textContent = 'Logging in...';
    try {
        const res  = await fetch('api/login.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ email, password }),
        });
        const data = await res.json();
        if (data.success) {
            showMessage('Login successful! Redirecting...', true);
            window.location.href = data.redirect;
        } else {
            showMessage(data.message);
        }
    } catch (err) {
        showMessage('Unable to connect. Please try again later.');
    } finally {
        loginBtn.disabled = false;
        loginBtn.textContent = 'Log In';
    }
}

loginBtn.addEventListener('click', doLogin);
[emailInput, passInput].forEach(el =>
    el.addEventListener('keydown', e => { if (e.key === 'Enter') doLogin(); })
);

// Eye button: show or hide the password
const toggleBtn = document.getElementById('togglePassword');
toggleBtn.addEventListener('click', function () {
    const show = passInput.type === 'password';
    passInput.type = show ? 'text' : 'password';
    toggleBtn.setAttribute('aria-pressed', String(show));
    toggleBtn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    passInput.focus();
});