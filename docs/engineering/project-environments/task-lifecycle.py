"""Render the managed task environment flow."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

with Diagram(
    'Project TASK startup and retirement | Existing implementation\nDotted arrows: ordered runtime steps, including indirect calls',
    filename=str(Path(__file__).with_suffix('')),
    show=False,
    direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'pad': '0.25', 'nodesep': '0.45', 'ranksep': '0.42'},
    node_attr={'fontname': 'DejaVu Sans', 'shape': 'box', 'fixedsize': 'false', 'labelloc': 'c',
               'width': '1.5', 'height': '0.5', 'margin': '0.15,0.09'},
    edge_attr={'fontname': 'DejaVu Sans', 'style': 'dotted'},
):
    cli = Node('fight-project → bin/project → scripts/project.php', nodeid='cli')
    selection = Node('Agent OS · ProjectEnvironment\nResolve slug and TASK against Git\nWorktrunk allocates only for worktree or up', nodeid='selection')
    with Cluster('up · enrolled TASK'):
        bind = Node('Domain supplier · DomainBinding::ensure\nQualify the exact checkout binding', nodeid='bind')
        up = Node('Docker · Compose up --wait\nSelected project, checkout and files', nodeid='up')
        preview = Node('Domain supplier · IngressPreview::start\nMatch binding, deploy preview, verify HTTPS', nodeid='preview')
        result = Node('Agent OS · ProjectEnvironment\nReport verified URLs in JSON', nodeid='result')
    with Cluster('down · enrolled TASK'):
        down = Node('Docker · scoped Compose down\nTeardown::requireAbsent checks selected resources', nodeid='down')
        retire = Node('Domain supplier · DomainCommand / DomainRetirement\nRetire the exact binding and guard cleanup', nodeid='retire')
        removal = Node('Agent OS · WorktreeRemoval\nRecheck absence and qualify exact source and ref', nodeid='removal')
        worktrunk = Node('Worktrunk / Git\nRemove eligible source and local ref', nodeid='worktrunk')

    cli >> Edge(label='1. Select and dispatch') >> selection
    selection >> Edge(label='2a. Up: ensure binding') >> bind
    bind >> Edge(label='3a. Start selected services') >> up
    up >> Edge(label='4a. Services ready') >> preview
    preview >> Edge(label='5a. Verified URLs') >> result
    selection >> Edge(label='2b. Look up binding, tear down') >> down
    down >> Edge(label='3b. Absent: retire binding') >> retire
    retire >> Edge(label='4b. Under supplier lock') >> removal
    removal >> Edge(label='5b. Guards pass: remove') >> worktrunk
