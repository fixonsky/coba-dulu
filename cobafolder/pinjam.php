<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Home Page</title>
    <link rel="stylesheet" href="styles.css">
    <style>
        /* Reset beberapa elemen default */
body, h1, h3, ul, li, a {
    margin: 0;
    padding: 0;
    text-decoration: none;
    list-style: none;
}

body {
    font-family: Arial, sans-serif;
    line-height: 1.6;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    min-height: 100vh;
}

.navbar {
    background-color: #333;
    color: white;
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 1rem;
}

.navbar .logo {
    font-size: 1.5rem;
    font-weight: bold;
}

.navbar .nav-links {
    display: flex;
}

.navbar .nav-links li {
    margin-left: 1rem;
}

.navbar .nav-links a {
    color: white;
    font-size: 1rem;
}

.container {
    display: flex;
    flex: 1;
}

.sidebar {
    background-color: #f4f4f4;
    width: 200px;
    padding: 1rem;
    border-right: 1px solid #ddd;
}

.sidebar h3 {
    margin-bottom: 1rem;
}

.sidebar ul {
    list-style: none;
}

.sidebar ul li {
    margin-bottom: 0.5rem;
}

.sidebar ul li a {
    color: #333;
    text-decoration: none;
}

.main-content {
    flex: 1;
    padding: 1rem;
}
        </style>
</head>
<body>
    <nav class="navbar">
        <div class="logo">Logo</div>
        <ul class="nav-links">
            <li><a href="#" onclick="loadContent('home')">Home</a></li>
            <li><a href="#" onclick="loadContent('link1')">Link 1</a></li>
            <li><a href="#" onclick="loadContent('link2')">Link 2</a></li>
            <li><a href="#" onclick="loadContent('link3')">Link 3</a></li>
        </ul>
    </nav>

    <div class="container">
        <aside class="sidebar">
            <h3>Sidebar</h3>
            <ul>
                <li><a href="#" onclick="loadContent('home')">Home</a></li>
                <li><a href="#" onclick="loadContent('link1')">Link 1</a></li>
                <li><a href="#" onclick="loadContent('link2')">Link 2</a></li>
                <li><a href="#" onclick="loadContent('link3')">Link 3</a></li>
            </ul>
        </aside>
        <main class="main-content" id="main-content">
            <h1>Welcome to the Home Page</h1>
            <p>This is the home page content.</p>
        </main>
    </div>

    <script>
        function loadContent(page) {
            const mainContent = document.getElementById('main-content');
            mainContent.innerHTML = '<p>Loading...</p>';

            fetch(`content/${page}.html`)
                .then(response => response.text())
                .then(data => {
                    mainContent.innerHTML = data;
                })
                .catch(error => {
                    mainContent.innerHTML = '<p>Error loading content.</p>';
                    console.error('Error:', error);
                });
        }
    </script>
</body>
</html>