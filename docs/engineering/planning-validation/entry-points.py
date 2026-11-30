from pathlib import Path

from diagrams import Diagram, Edge, Node

output = str(Path(__file__).with_suffix(''))

with Diagram(
    'Planning validation — existing implementation at 7ef6ef37',
    filename=output, outformat='png', show=False, direction='TB',
    graph_attr={
        'fontname': 'DejaVu Sans', 'fontsize': '20', 'ranksep': '0.6',
        'splines': 'polyline', 'pad': '0.2', 'labelloc': 't',
    },
    node_attr={
        'fontname': 'DejaVu Sans', 'fontsize': '14', 'shape': 'box',
        'fixedsize': 'false', 'labelloc': 'c', 'width': '0', 'height': '0', 'margin': '0.18,0.12',
    },
    edge_attr={'fontname': 'DejaVu Sans', 'fontsize': '12'},
):
    wrapper = Node('Host command: ./bin/planning-check\nFirst compatible runtime wins', nodeid='wrapper')
    host = Node('Host PHP CLI', nodeid='host')
    running = Node('Checkout’s running web container\nRefresh and preflight need a writable bind\nand run as the caller', nodeid='running')
    fresh = Node('Prepared one-shot planning image\nMounts this checkout', nodeid='fresh')
    build = Node('Application build: scripts/build.php\nPHP in the build environment or on GitHub', nodeid='build')
    cli = Node('Shared entry point: scripts/planning_portfolio.php\nRules owned by scripts/PlanningPortfolio.php', nodeid='cli')
    planning = Node('Markdown records and generated views', nodeid='planning')
    legend = Node('Dotted arrow = runtime call or data access', nodeid='legend', shape='plaintext')

    wrapper >> Edge(style='dotted', label='1. Try host PHP') >> host
    wrapper >> Edge(style='dotted', label='2. If unavailable, try running PHP') >> running
    wrapper >> Edge(style='dotted', label='3. Otherwise, run the prepared image') >> fresh
    for runtime in (host, running, fresh):
        runtime >> Edge(style='dotted', label='Calls the validator') >> cli
    build >> Edge(style='dotted', label='Calls PHP directly, before checking reuse') >> cli
    cli >> Edge(style='dotted', label='Reads by default; refreshes only with --write') >> planning
    planning >> Edge(style='invis') >> legend
