// Schedule request form that faculty use (no login needed)
const msg = document.getElementById('rqMessage');
const sendBtn = document.getElementById('sendBtn');

function show(text, ok = false) {
    msg.textContent = text;
    msg.style.color = ok ? '#5ad08a' : '#ff6b6b';
}

async function loadOptions() {
    try {
        const res = await fetch('api/public_options.php');
        const data = await res.json();
        const fac = document.getElementById('faculty');
        const sub = document.getElementById('subject');

        fac.innerHTML = '<option value="">- Select your name -</option>';
        data.faculty.forEach(f => {
            const o = document.createElement('option');
            o.value = f.id; o.textContent = f.full_name;
            fac.appendChild(o);
        });
        data.subjects.forEach(s => {
            const o = document.createElement('option');
            o.value = s.id; o.textContent = s.subject_code + ' - ' + s.subject_name;
            sub.appendChild(o);
        });
        if (!data.faculty.length) show('No faculty registered yet. Please contact the admin.');
    } catch (e) {
        show('Unable to connect. Please try again later.');
    }
}

sendBtn.addEventListener('click', async () => {
    const body = {
        faculty_id:  document.getElementById('faculty').value,
        subject_id:  document.getElementById('subject').value,
        day_of_week: document.getElementById('day').value,
        start_time:  document.getElementById('start').value,
        end_time:    document.getElementById('end').value,
        notes:       document.getElementById('notes').value,
        website:     document.getElementById('website').value,
    };
    sendBtn.disabled = true;
    try {
        const res = await fetch('api/request_submit.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(body),
        });
        const data = await res.json();
        show(data.message, data.success);
        if (data.success) {
            document.getElementById('start').value = '';
            document.getElementById('end').value = '';
            document.getElementById('notes').value = '';
        }
    } catch (e) {
        show('Unable to connect. Please try again later.');
    } finally {
        sendBtn.disabled = false;
    }
});

loadOptions();